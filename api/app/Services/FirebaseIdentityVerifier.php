<?php

namespace App\Services;

use Kreait\Firebase\Contract\Auth;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

class FirebaseIdentityVerifier
{
    /** The sign-in providers Ekin accepts. Apple's is required by App Store rules whenever another third-party sign-in is offered. */
    public const PROVIDERS = ['google.com', 'apple.com'];

    public function __construct(private Auth $auth) {}

    public function verify(string $idToken): array
    {
        try {
            $token = $this->auth->verifyIdToken($idToken, true);
            $claims = $token->claims();
            $uid = $claims->get('sub');
            $email = $claims->get('email');
            $firebase = $claims->get('firebase', []);
            if (! is_string($uid) || $uid === '' || strlen($uid) > 128
                || ! is_string($email) || strlen($email) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)
                || $claims->get('email_verified') !== true || ! in_array($firebase['sign_in_provider'] ?? null, self::PROVIDERS, true)) {
                throw new \UnexpectedValueException('A verified Google or Apple identity is required.');
            }
            if ($this->auth->getUser($uid)->disabled) {
                throw new \UnexpectedValueException('Account disabled.');
            }
            $name = $claims->get('name');
            return ['uid' => $uid, 'provider' => $firebase['sign_in_provider'], 'email' => mb_strtolower($email), 'name' => is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 100) : 'Grower'];
        } catch (\Throwable) {
            // Never log ID tokens, credential content or provider exceptions.
            throw new UnauthorizedHttpException('Bearer', 'Sign-in could not be verified. Please try signing in again.');
        }
    }
}
