<?php

namespace App\Http\Controllers;

use App\Models\Space;
use App\Models\SpaceInvite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Share a growing space with another person. The owner creates a short-lived single-use code; the other person enters it and
 * becomes a member. Members can see the space, complete checks, add plants and write journal entries. Only the owner can change
 * the space, invite people, remove others or delete it. Members see each other's names but never email addresses.
 */
class SharingController extends Controller
{
    private const INVITE_DAYS = 7;
    private const MAX_ACTIVE_INVITES = 5;
    // No 0/O or 1/I/L, so a code read aloud or typed from a message is hard to get wrong.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private function ownedSpace(Request $r, $id): Space
    {
        $space = Space::accessibleBy($r->user())->findOrFail($id);
        abort_unless($space->isOwnedBy($r->user()), 403, 'Only the space owner can do this.');

        return $space;
    }

    public function members(Request $r, $id)
    {
        $space = Space::accessibleBy($r->user())->with(['user:id,name', 'members:id,name'])->findOrFail($id);
        $isOwner = $space->isOwnedBy($r->user());

        return [
            'space_id' => $space->id,
            'role' => $isOwner ? 'owner' : 'member',
            'owner' => ['id' => $space->user->id, 'name' => $space->user->name],
            'members' => $space->members->map(fn ($m) => ['id' => $m->id, 'name' => $m->name])->values(),
            'invites' => $isOwner ? SpaceInvite::where('space_id', $space->id)->where('expires_at', '>', now())->get(['code', 'expires_at'])->values() : [],
        ];
    }

    public function invite(Request $r, $id)
    {
        $space = $this->ownedSpace($r, $id);
        SpaceInvite::where('space_id', $space->id)->where('expires_at', '<=', now())->delete();
        if (SpaceInvite::where('space_id', $space->id)->count() >= self::MAX_ACTIVE_INVITES) {
            throw ValidationException::withMessages(['invite' => 'This space already has several open invitations. Revoke one first.']);
        }
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (SpaceInvite::where('code', $code)->exists());
        $invite = SpaceInvite::create(['space_id' => $space->id, 'created_by' => $r->user()->id, 'code' => $code, 'expires_at' => now()->addDays(self::INVITE_DAYS)]);

        return response()->json(['code' => $invite->code, 'expires_at' => $invite->expires_at->toIso8601String()], 201);
    }

    public function revoke(Request $r, $id, string $code)
    {
        $space = $this->ownedSpace($r, $id);
        SpaceInvite::where('space_id', $space->id)->where('code', strtoupper($code))->delete();

        return response()->noContent();
    }

    /** Join a space with an invitation code. The code is single use. */
    public function redeem(Request $r)
    {
        $v = $r->validate(['code' => 'required|string|max:20']);
        $invalid = fn () => throw ValidationException::withMessages(['code' => 'That invitation is not valid or has expired. Ask for a new code.']);

        return DB::transaction(function () use ($r, $v, $invalid) {
            $invite = SpaceInvite::where('code', Str::upper(preg_replace('/\s+/', '', $v['code'])))->where('expires_at', '>', now())->lockForUpdate()->first() ?? $invalid();
            $space = Space::find($invite->space_id) ?? $invalid();
            if ($space->isOwnedBy($r->user())) {
                throw ValidationException::withMessages(['code' => 'You already own this space.']);
            }
            $space->members()->syncWithoutDetaching([$r->user()->id]);
            $invite->delete();

            return ['space' => ['id' => $space->id, 'name' => $space->name]];
        });
    }

    /** The owner can remove anyone; a member can remove themselves (leave). */
    public function removeMember(Request $r, $id, $userId)
    {
        $space = Space::accessibleBy($r->user())->findOrFail($id);
        abort_unless($space->isOwnedBy($r->user()) || (int) $userId === $r->user()->id, 403, 'Only the owner can remove other people.');
        $space->members()->detach((int) $userId);

        return response()->noContent();
    }
}
