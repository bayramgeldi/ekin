<?php

namespace Tests\Feature;

use App\Models\CareTask;
use App\Models\SpaceInvite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SharingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function account(string $name, string $email): string
    {
        return $this->postJson('/api/register', ['name' => $name, 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    /** @return array{0: string, 1: string, 2: int, 3: int} owner token, member token, space id, plant id */
    private function shared(): array
    {
        $owner = $this->account('Olivia', 'olivia@example.com');
        $space = $this->withToken($owner)->postJson('/api/spaces', ['name' => 'Balcony', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->assertCreated()->json('id');
        $plant = $this->withToken($owner)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(3)->toDateString()])->assertCreated()->json('id');
        $member = $this->account('Mehmet', 'mehmet@example.com');
        $code = $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->assertCreated()->json('code');
        $this->withToken($member)->postJson('/api/invites/redeem', ['code' => $code])->assertOk()->assertJsonPath('space.id', $space);

        return [$owner, $member, $space, $plant];
    }

    public function test_a_member_sees_the_space_and_can_care_for_plants_but_not_manage_the_space(): void
    {
        [$owner, $member, $space, $plant] = $this->shared();
        $garden = $this->withToken($member)->getJson('/api/garden')->assertOk();
        $garden->assertJsonCount(1, 'spaces')->assertJsonPath('spaces.0.role', 'member')->assertJsonPath('spaces.0.owner_name', 'Olivia')->assertJsonPath('spaces.0.plants.0.name', 'Basil');
        $this->assertSame('owner', $this->withToken($owner)->getJson('/api/garden')->json('spaces.0.role'));

        $task = CareTask::where('plant_id', $plant)->whereNull('completed_at')->firstOrFail();
        $this->withToken($member)->postJson('/api/tasks/'.$task->id.'/complete', ['soil' => 'damp'])->assertOk();
        $this->assertSame(1, CareTask::where('plant_id', $plant)->whereNull('completed_at')->count());
        $this->withToken($member)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Mint', 'species' => 'parsley', 'planted_at' => now()->toDateString()])->assertCreated();
        $this->withToken($member)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => 'Watered lightly'])->assertCreated();
        $this->withToken($member)->getJson('/api/plants/'.$plant.'/events')->assertOk();
        $this->assertContains($plant, array_column($this->withToken($member)->getJson('/api/events')->json('events'), 'plant_id'));

        $timeline = $this->withToken($owner)->getJson('/api/plants/'.$plant.'/journal')->json('items');
        $check = collect($timeline)->firstWhere('type', 'check');
        $this->assertSame('Mehmet', $check['by'], 'the owner can see who did the check');

        $this->withToken($member)->patchJson('/api/spaces/'.$space, ['name' => 'Mine'])->assertNotFound();
        $this->withToken($member)->deleteJson('/api/spaces/'.$space)->assertNotFound();
        $this->withToken($member)->postJson('/api/spaces/'.$space.'/invites')->assertForbidden();
        $this->withToken($member)->deleteJson('/api/spaces/'.$space.'/members/'.\App\Models\User::where('email', 'olivia@example.com')->value('id'))->assertForbidden();
    }

    public function test_members_list_shows_names_only_and_invites_only_to_the_owner(): void
    {
        [$owner, $member, $space] = $this->shared();
        $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->assertCreated();
        $asOwner = $this->withToken($owner)->getJson('/api/spaces/'.$space.'/members')->assertOk();
        $asOwner->assertJsonPath('role', 'owner')->assertJsonPath('owner.name', 'Olivia')->assertJsonPath('members.0.name', 'Mehmet')->assertJsonCount(1, 'invites');
        $this->assertStringNotContainsString('@', json_encode($asOwner->json()), 'no email addresses are exposed');
        $asMember = $this->withToken($member)->getJson('/api/spaces/'.$space.'/members')->assertOk();
        $asMember->assertJsonPath('role', 'member')->assertJsonCount(0, 'invites');
    }

    public function test_invitation_codes_are_single_use_expire_and_reject_bad_input(): void
    {
        $owner = $this->account('Olivia', 'olivia@example.com');
        $space = $this->withToken($owner)->postJson('/api/spaces', ['name' => 'Balcony', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->assertCreated()->json('id');
        $code = $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->assertCreated()->json('code');
        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{8}$/', $code);
        $this->withToken($owner)->postJson('/api/invites/redeem', ['code' => $code])->assertUnprocessable()->assertJsonValidationErrors('code');

        $second = $this->account('Second', 'second@example.com');
        $this->withToken($second)->postJson('/api/invites/redeem', ['code' => 'NOSUCH00'])->assertUnprocessable();
        $this->withToken($second)->postJson('/api/invites/redeem', ['code' => strtolower(substr($code, 0, 4).' '.substr($code, 4))])->assertOk();
        $third = $this->account('Third', 'third@example.com');
        $this->withToken($third)->postJson('/api/invites/redeem', ['code' => $code])->assertUnprocessable();

        $expired = $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->json('code');
        SpaceInvite::where('code', $expired)->update(['expires_at' => now()->subMinute()]);
        $this->withToken($third)->postJson('/api/invites/redeem', ['code' => $expired])->assertUnprocessable();

        $revoked = $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->json('code');
        $this->withToken($owner)->deleteJson('/api/spaces/'.$space.'/invites/'.$revoked)->assertNoContent();
        $this->withToken($third)->postJson('/api/invites/redeem', ['code' => $revoked])->assertUnprocessable();
        $this->withToken($third)->getJson('/api/garden')->assertJsonCount(0, 'spaces');
    }

    public function test_the_number_of_open_invitations_is_limited(): void
    {
        $owner = $this->account('Olivia', 'olivia@example.com');
        $space = $this->withToken($owner)->postJson('/api/spaces', ['name' => 'Balcony', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->assertCreated()->json('id');
        for ($i = 0; $i < 5; $i++) {
            $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->assertCreated();
        }
        $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->assertUnprocessable();
    }

    public function test_owner_can_remove_a_member_and_a_member_can_leave(): void
    {
        [$owner, $member, $space, $plant] = $this->shared();
        $memberId = \App\Models\User::where('email', 'mehmet@example.com')->value('id');
        $this->withToken($member)->deleteJson('/api/spaces/'.$space.'/members/'.$memberId)->assertNoContent();
        $this->withToken($member)->getJson('/api/garden')->assertJsonCount(0, 'spaces');
        $this->withToken($member)->getJson('/api/plants/'.$plant.'/events')->assertNotFound();

        $code = $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->json('code');
        $this->withToken($member)->postJson('/api/invites/redeem', ['code' => $code])->assertOk();
        $this->withToken($owner)->deleteJson('/api/spaces/'.$space.'/members/'.$memberId)->assertNoContent();
        $this->withToken($member)->getJson('/api/garden')->assertJsonCount(0, 'spaces');
    }

    public function test_strangers_cannot_see_or_join_without_a_code_and_deleting_the_owner_removes_the_space(): void
    {
        [$owner, $member, $space, $plant] = $this->shared();
        $stranger = $this->account('Stranger', 'stranger@example.com');
        $this->withToken($stranger)->getJson('/api/spaces/'.$space.'/members')->assertNotFound();
        $this->withToken($stranger)->postJson('/api/spaces/'.$space.'/invites')->assertNotFound();
        $this->withToken($stranger)->getJson('/api/plants/'.$plant.'/journal')->assertNotFound();
        $this->withToken($owner)->deleteJson('/api/account', ['password' => 'a-long-password'])->assertNoContent();
        $this->withToken($member)->getJson('/api/garden')->assertOk()->assertJsonCount(0, 'spaces');
    }
}
