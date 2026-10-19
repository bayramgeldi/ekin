<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ApiTokens;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $r, ApiTokens $tokens)
    {
        $v = $r->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users', 'password' => 'required|string|min:10|max:200']);
        $user = User::create($v);

        return response()->json(['token' => $tokens->issue($user), 'user' => $user], 201);
    }

    public function login(Request $r, ApiTokens $tokens)
    {
        $v = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = User::where('email', $v['email'])->first();
        abort_unless($user && Hash::check($v['password'], $user->password), 401, 'Email or password is incorrect.');

        return ['token' => $tokens->issue($user), 'user' => $user];
    }
}
