<?php

namespace Tests\Feature;

use App\Filament\Resources\AdminActions\Pages\ListAdminActions;
use App\Filament\Resources\AiUsages\Pages\ListAiUsages;
use App\Filament\Resources\BillingEvents\Pages\ListBillingEvents;
use App\Filament\Resources\PlantIcons\Pages\ListPlantIcons;
use App\Filament\Resources\Plants\Pages\ListPlants;
use App\Filament\Resources\Spaces\Pages\ListSpaces;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\ViewUser;
use App\Filament\Widgets\AiFeaturesChart;
use App\Filament\Widgets\AiStats;
use App\Filament\Widgets\AiUsageChart;
use App\Filament\Widgets\BillingStats;
use App\Filament\Widgets\PlatformStats;
use App\Filament\Widgets\SignupsChart;
use App\Models\AdminAction;
use App\Models\AiUsage;
use App\Models\BillingEvent;
use App\Models\Plant;
use App\Models\PlantIcon;
use App\Models\Space;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Kreait\Firebase\Contract\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $email, array $extra = []): User
    {
        $user = new User(['name' => 'Person', 'email' => $email, 'password' => 'a-long-password']);
        $user->forceFill(array_replace(['email_verified_at' => now()], $extra))->save();

        return $user;
    }

    private function admin(string $email = 'admin@example.com'): User
    {
        return $this->makeUser($email, ['is_admin' => true, 'app_authentication_secret' => 'JBSWY3DPEHPK3PXP', 'app_authentication_recovery_codes' => ['aaaa-bbbb', 'cccc-dddd']]);
    }

    private function asAdmin(?User $admin = null): User
    {
        $admin ??= $this->admin();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $admin;
    }

    // ---- who may get in

    public function test_only_confirmed_admins_may_open_the_panel(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertTrue($this->makeUser('a@example.com', ['is_admin' => true])->canAccessPanel($panel));
        $this->assertFalse($this->makeUser('b@example.com')->canAccessPanel($panel));
        $this->assertFalse($this->makeUser('c@example.com', ['is_admin' => true, 'email_verified_at' => null])->canAccessPanel($panel));
    }

    public function test_the_login_page_is_public_but_everything_else_needs_an_admin(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('robots', false);
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/users')->assertRedirect('/admin/login');
        $this->actingAs($this->makeUser('plain@example.com'))->get('/admin')->assertForbidden();
        $this->actingAs($this->makeUser('plain2@example.com', ['is_admin' => true, 'email_verified_at' => null]))->get('/admin')->assertForbidden();
    }

    public function test_an_admin_without_an_authenticator_app_is_sent_to_set_one_up(): void
    {
        $noMfa = $this->makeUser('nomfa@example.com', ['is_admin' => true]);
        $this->actingAs($noMfa)->get('/admin')->assertRedirect();
        $this->assertStringNotContainsString('/admin/login', (string) $this->actingAs($noMfa)->get('/admin')->headers->get('Location'));
        // With an authenticator app already set up they are asked for its code at the sign-in page (nothing is shown without it).
        $this->actingAs($this->admin())->get('/admin')->assertRedirect(url('/admin/login'));
    }

    public function test_the_admin_flag_cannot_be_set_through_the_app(): void
    {
        $token = $this->postJson('/api/register', ['name' => 'G', 'email' => 'sneaky@example.com', 'password' => 'a-long-password', 'is_admin' => true])->assertCreated()->json('token');
        $this->withToken($token)->patchJson('/api/me', ['reminder_hour' => 9, 'is_admin' => true])->assertOk();
        $this->withToken($token)->patchJson('/api/me/preferences', ['is_admin' => true]);
        $this->assertFalse(User::where('email', 'sneaky@example.com')->first()->is_admin);
        $this->assertArrayNotHasKey('is_admin', $this->withToken($token)->getJson('/api/garden')->json('user'));
        $this->assertArrayNotHasKey('app_authentication_secret', $this->withToken($token)->getJson('/api/garden')->json('user'));
    }

    // ---- the command

    public function test_the_command_grants_and_revokes_admin_access(): void
    {
        $this->makeUser('promote@example.com');
        $this->artisan('ekin:make-admin', ['email' => 'Promote@Example.com'])->assertSuccessful();
        $this->assertTrue(User::where('email', 'promote@example.com')->first()->is_admin);
        $this->artisan('ekin:make-admin', ['email' => 'promote@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertFalse(User::where('email', 'promote@example.com')->first()->is_admin);
        $this->artisan('ekin:make-admin', ['email' => 'nobody@example.com'])->assertFailed();
        $this->makeUser('unconfirmed@example.com', ['email_verified_at' => null]);
        $this->artisan('ekin:make-admin', ['email' => 'unconfirmed@example.com'])->assertSuccessful()->expectsOutputToContain('not confirmed');
    }

    public function test_the_command_can_create_an_admin_with_a_strong_password(): void
    {
        $this->artisan('ekin:make-admin', ['email' => 'new@example.com', '--create' => true])->expectsQuestion('Password for the new admin (at least 12 characters)', 'short')->assertFailed();
        $this->assertNull(User::where('email', 'new@example.com')->first());
        $this->artisan('ekin:make-admin', ['email' => 'new@example.com', '--create' => true])->expectsQuestion('Password for the new admin (at least 12 characters)', 'a-long-enough-password')->assertSuccessful();
        $created = User::where('email', 'new@example.com')->first();
        $this->assertTrue($created->is_admin);
        $this->assertNotNull($created->email_verified_at);
        $this->assertTrue(Hash::check('a-long-enough-password', $created->password));
    }

    // ---- users

    public function test_admins_can_find_users_and_see_their_plan_and_ai_use(): void
    {
        $this->asAdmin();
        $pro = $this->makeUser('pro@example.com', ['plan' => 'pro', 'plan_expires_at' => now()->addDays(10)]);
        $free = $this->makeUser('free@example.com');
        $unconfirmed = $this->makeUser('unconfirmed@example.com', ['email_verified_at' => null]);
        AiUsage::create(['user_id' => $free->id, 'feature' => 'api/helper', 'units' => 3, 'created_at' => now()]);
        Livewire::test(ListUsers::class)->assertCanSeeTableRecords([$pro, $free, $unconfirmed])
            ->searchTable('pro@')->assertCanSeeTableRecords([$pro])->assertCanNotSeeTableRecords([$free])
            ->searchTable('')->filterTable('unconfirmed', ['isActive' => true])->assertCanSeeTableRecords([$unconfirmed])->assertCanNotSeeTableRecords([$pro, $free]);
        Livewire::test(ListUsers::class)->filterTable('plan', 'pro')->assertCanSeeTableRecords([$pro])->assertCanNotSeeTableRecords([$free]);
        Livewire::test(ViewUser::class, ['record' => $free->id])->assertSuccessful()->assertSee('3 of ')->assertSee('free@example.com');
    }

    public function test_linked_sign_in_filters_distinguish_apple_google_legacy_and_password_accounts(): void
    {
        $admin = $this->asAdmin();
        $apple = $this->makeUser('hidden@privaterelay.appleid.com', ['firebase_uid' => 'apple-private-uid', 'firebase_provider' => 'apple.com']);
        $google = $this->makeUser('google@example.com', ['firebase_uid' => 'google-uid', 'firebase_provider' => 'google.com']);
        $legacy = $this->makeUser('legacy@example.com', ['firebase_uid' => 'legacy-uid']);
        $password = $this->makeUser('password@example.com');
        // A stale provider field without an identity must not count as a linked account.
        $unlinked = $this->makeUser('unlinked@example.com', ['firebase_provider' => 'apple.com']);
        Livewire::test(ListUsers::class)->filterTable('sign_in_provider', 'apple.com')
            ->assertCanSeeTableRecords([$apple])->assertCanNotSeeTableRecords([$google, $legacy, $password, $unlinked, $admin])
            ->assertTableColumnStateSet('sign_in_provider', 'apple.com', $apple);
        Livewire::test(ListUsers::class)->filterTable('sign_in_provider', 'google.com')
            ->assertCanSeeTableRecords([$google, $legacy])->assertCanNotSeeTableRecords([$apple, $password, $unlinked]);
        Livewire::test(ListUsers::class)->filterTable('sign_in_provider', 'password')
            ->assertCanSeeTableRecords([$password, $unlinked])->assertCanNotSeeTableRecords([$apple, $google, $legacy]);
        $otherApple = $this->makeUser('apple@example.com', ['firebase_uid' => 'apple-public-uid', 'firebase_provider' => 'apple.com']);
        Livewire::test(ListUsers::class)->filterTable('apple_relay', ['isActive' => true])
            ->assertCanSeeTableRecords([$apple])->assertCanNotSeeTableRecords([$otherApple, $google, $legacy, $password]);
        Livewire::test(ViewUser::class, ['record' => $apple->id])->assertSuccessful()
            ->assertSee('Apple')->assertSee('private relay')->assertDontSee('apple-private-uid');
    }

    public function test_confirmation_is_consistent_between_the_list_and_detail_for_linked_accounts(): void
    {
        $this->asAdmin();
        $apple = $this->makeUser('unconfirmed-apple@example.com', ['email_verified_at' => null, 'firebase_uid' => 'apple-id', 'firebase_provider' => 'apple.com']);
        Livewire::test(ListUsers::class)->filterTable('unconfirmed', ['isActive' => true])
            ->assertCanSeeTableRecords([$apple])->assertTableColumnStateSet('email_verified', false, $apple);
        Livewire::test(ViewUser::class, ['record' => $apple->id])->assertSee('Not recorded');
        config(['garden.ai_enabled' => false]);
        Livewire::test(ViewUser::class, ['record' => $apple->id])->assertSee('AI service switched off or daily cap reached');
    }

    public function test_admin_deletion_of_an_apple_account_also_removes_its_firebase_identity(): void
    {
        $this->asAdmin();
        $apple = $this->makeUser('delete@privaterelay.appleid.com', ['firebase_uid' => 'apple-delete-uid', 'firebase_provider' => 'apple.com']);
        $this->mock(Auth::class)->shouldReceive('deleteUser')->once()->with('apple-delete-uid');
        Livewire::test(ListUsers::class)->callTableAction('deleteAccount', $apple, ['reason' => 'Account owner requested deletion'])
            ->assertHasNoTableActionErrors();
        $this->assertNull(User::find($apple->id));
        $this->assertSame('user.delete', AdminAction::first()->action);
    }

    public function test_granting_and_ending_pro_changes_the_plan_and_is_audited(): void
    {
        $admin = $this->asAdmin();
        $person = $this->makeUser('plan@example.com');
        Livewire::test(ListUsers::class)->callTableAction('grantPro', $person, ['days' => 90])->assertHasNoTableActionErrors();
        $person->refresh();
        $this->assertTrue($person->isPro());
        $this->assertEqualsWithDelta(now()->addDays(90)->timestamp, $person->plan_expires_at->timestamp, 5);
        Livewire::test(ListUsers::class)->callTableAction('endPro', $person);
        $this->assertFalse($person->fresh()->isPro());
        $log = AdminAction::orderBy('id')->get();
        $this->assertSame(['user.grant_pro', 'user.end_pro'], $log->pluck('action')->all());
        $this->assertSame([$admin->id, 'plan@example.com'], [$log[0]->admin_id, $log[0]->target_label]);
        $this->assertSame(['days' => 90], $log[0]->details);
    }

    public function test_store_subscribers_are_labelled_and_a_grant_ending_never_touches_a_purchase(): void
    {
        $this->asAdmin();
        $store = $this->makeUser('store@example.com', ['store_pro_until' => now()->addDays(20), 'store_product' => 'ekin_pro_monthly']);
        $gift = $this->makeUser('gift@example.com', ['plan' => 'pro', 'plan_expires_at' => now()->addDays(5)]);
        $free = $this->makeUser('plain-free@example.com');
        Livewire::test(ListUsers::class)->assertSee('pro (store)')->assertSee('pro (granted)')
            ->filterTable('plan', 'pro')->assertCanSeeTableRecords([$store, $gift])->assertCanNotSeeTableRecords([$free])
            ->assertTableActionHidden('endPro', $store)->assertTableActionVisible('endPro', $gift);
        Livewire::test(ListUsers::class)->filterTable('plan', 'free')->assertCanSeeTableRecords([$free])->assertCanNotSeeTableRecords([$store, $gift]);
        Livewire::test(ViewUser::class, ['record' => $store->id])->assertSee('ekin_pro_monthly');
        Livewire::test(PlatformStats::class)->assertSee('1 from the store, 1 granted');
    }

    public function test_an_unconfirmed_email_can_be_confirmed_by_an_admin(): void
    {
        $this->asAdmin();
        $person = $this->makeUser('stuck@example.com', ['email_verified_at' => null]);
        Livewire::test(ListUsers::class)->callTableAction('markConfirmed', $person);
        $this->assertNotNull($person->fresh()->email_verified_at);
        $this->assertSame('user.confirm_email', AdminAction::first()->action);
    }

    public function test_deleting_an_account_removes_everything_needs_a_reason_and_never_applies_to_admins_or_yourself(): void
    {
        $admin = $this->asAdmin();
        $other = $this->admin('other-admin@example.com');
        $person = $this->makeUser('leaving@example.com');
        $space = Space::forceCreate(['user_id' => $person->id, 'name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 5]);
        Plant::forceCreate(['space_id' => $space->id, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()]);
        AiUsage::create(['user_id' => $person->id, 'feature' => 'x', 'units' => 1, 'created_at' => now()]);
        Livewire::test(ListUsers::class)->callTableAction('deleteAccount', $person, [])->assertHasTableActionErrors(['reason' => 'required']);
        $this->assertNotNull(User::find($person->id));
        Livewire::test(ListUsers::class)->callTableAction('deleteAccount', $person, ['reason' => 'Asked by email on 25 Oct'])->assertHasNoTableActionErrors();
        $this->assertNull(User::find($person->id));
        $this->assertSame(0, Plant::count() + Space::count() + AiUsage::count());
        $this->assertSame('Asked by email on 25 Oct', AdminAction::where('action', 'user.delete')->first()->details['reason']);
        Livewire::test(ListUsers::class)->assertTableActionHidden('deleteAccount', $other)->assertTableActionHidden('deleteAccount', $admin);
    }

    public function test_the_panel_never_shows_secrets_notes_or_locations(): void
    {
        $this->asAdmin();
        $person = $this->makeUser('private@example.com', ['firebase_uid' => 'google-secret-uid']);
        $space = Space::forceCreate(['user_id' => $person->id, 'name' => 'Balcony', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => false, 'drainage' => true, 'timezone' => 'UTC', 'latitude' => 41.123456, 'longitude' => 29.654321, 'volume_litres' => 5]);
        Plant::forceCreate(['space_id' => $space->id, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString(), 'notes' => 'PRIVATE-NOTE-TEXT']);
        $html = Livewire::test(ListPlants::class)->assertSuccessful()->html().Livewire::test(ViewUser::class, ['record' => $person->id])->html()
            .Livewire::test(ListSpaces::class)->html();
        foreach (['PRIVATE-NOTE-TEXT', 'google-secret-uid', '41.123456', '29.654321', 'a-long-password'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, $secret);
        }
        $this->assertStringContainsString('private@example.com', $html);
    }

    // ---- other resources and the dashboard

    public function test_ai_use_plants_and_the_audit_log_list_their_rows(): void
    {
        $this->asAdmin();
        $person = $this->makeUser('rows@example.com');
        $row = AiUsage::create(['user_id' => $person->id, 'feature' => 'api/helper', 'units' => 1, 'prompt_tokens' => 10, 'completion_tokens' => 5, 'created_at' => now()]);
        Livewire::test(ListAiUsages::class)->assertCanSeeTableRecords([$row])->assertSee('rows@example.com');
        $audit = AdminAction::create(['admin_email' => 'a@example.com', 'action' => 'user.grant_pro', 'details' => ['days' => 30]]);
        Livewire::test(ListAdminActions::class)->assertCanSeeTableRecords([$audit]);
    }

    public function test_plant_pictures_show_as_images_and_can_be_redrawn_or_deleted(): void
    {
        $this->asAdmin();
        config(['garden.ai_base_url' => 'https://gemini.test/v1', 'garden.ai_model' => 'm', 'garden.ai_key' => 'k']);
        Http::preventStrayRequests();
        $icon = PlantIcon::create(['key' => 'tomato', 'label' => 'Tomato', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="1" cy="1" r="1"/></svg>']);
        $html = Livewire::test(ListPlantIcons::class)->assertCanSeeTableRecords([$icon])->html();
        $this->assertStringContainsString('data:image/svg+xml;base64,', $html);
        $this->assertStringNotContainsString('<circle', $html); // never inlined into the page
        $new = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect x="1" y="1" width="9" height="9" fill="#4f8a4b"/></svg>';
        Http::fake(['gemini.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['svg' => $new])]]]])]);
        Livewire::test(ListPlantIcons::class)->callTableAction('redraw', $icon);
        $this->assertStringContainsString('<rect', $icon->fresh()->svg);
        Livewire::test(ListPlantIcons::class)->callTableAction('remove', $icon);
        $this->assertNull(PlantIcon::find($icon->id));
        $this->assertSame(['icon.redraw', 'icon.delete'], AdminAction::orderBy('id')->pluck('action')->all());
    }

    public function test_billing_events_are_listed_read_only_and_the_subscription_widget_counts_them(): void
    {
        $this->asAdmin();
        Livewire::test(BillingStats::class)->assertSee('RevenueCat is not set up');
        config(['garden.revenuecat_secret_key' => 'sk_test']);
        $monthly = $this->makeUser('m@example.com', ['store_pro_until' => now()->addDays(3), 'store_product' => 'ekin_pro_monthly']);
        $this->makeUser('y@example.com', ['store_pro_until' => now()->addDays(300), 'store_product' => 'ekin_pro_yearly']);
        $ok = BillingEvent::create(['provider' => 'revenuecat', 'event_id' => 'a', 'type' => 'RENEWAL', 'user_id' => $monthly->id, 'product' => 'ekin_pro_monthly', 'outcome' => 'synced']);
        $bad = BillingEvent::create(['provider' => 'revenuecat', 'event_id' => 'b', 'type' => 'CANCELLATION', 'outcome' => 'failed']);
        Livewire::test(ListBillingEvents::class)->assertCanSeeTableRecords([$ok, $bad])->assertSee('m@example.com')
            ->filterTable('outcome', 'failed')->assertCanSeeTableRecords([$bad])->assertCanNotSeeTableRecords([$ok]);
        Livewire::test(BillingStats::class)->assertSee('2')->assertSee('1 monthly, 1 yearly')->assertSee('1 failed');
    }

    public function test_an_admin_can_recheck_a_person_with_the_store_and_the_check_is_audited(): void
    {
        $this->asAdmin();
        $person = $this->makeUser('paid@example.com');
        Livewire::test(ListUsers::class)->assertTableActionHidden('checkStore', $person);
        config(['garden.revenuecat_secret_key' => 'sk_test', 'garden.revenuecat_api_url' => 'https://api.revenuecat.com/v1', 'garden.revenuecat_entitlement' => 'pro']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['api.revenuecat.com/*' => Http::response(['subscriber' => ['entitlements' => ['pro' => ['expires_date' => now()->addDays(30)->toIso8601String(), 'product_identifier' => 'ekin_pro_yearly']]]])]);
        Livewire::test(ListUsers::class)->callTableAction('checkStore', $person)->assertNotified();
        $this->assertSame('store', $person->fresh()->proSource());
        $this->assertSame('user.check_store', AdminAction::latest('id')->first()->action);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['api.revenuecat.com/*' => Http::response([], 500)]);
        Livewire::test(ListUsers::class)->callTableAction('checkStore', $person)->assertNotified('RevenueCat could not be reached; nothing changed');
        $this->assertSame('store', $person->fresh()->proSource());
    }

    public function test_the_dashboard_widgets_render_with_and_without_data(): void
    {
        $this->asAdmin();
        foreach ([PlatformStats::class, BillingStats::class, AiStats::class, SignupsChart::class, AiUsageChart::class, AiFeaturesChart::class] as $widget) {
            Livewire::test($widget)->assertSuccessful();
        }
        $person = $this->makeUser('stats@example.com');
        AiUsage::create(['user_id' => $person->id, 'feature' => 'api/helper', 'units' => 2, 'prompt_tokens' => 100, 'completion_tokens' => 40, 'created_at' => now()]);
        AiUsage::create(['user_id' => $person->id, 'feature' => 'api/plants/{id}/photo-check', 'units' => 3, 'created_at' => now()->subDays(3)]);
        config(['garden.ai_daily_call_cap' => 10]);
        Livewire::test(AiStats::class)->assertSee('AI is on')->assertSee('/ 10')->assertSee('140');
        Livewire::test(PlatformStats::class)->assertSee('People')->assertSee('Used AI in 30 days');
        Livewire::test(AiUsageChart::class)->assertSuccessful();
    }
}
