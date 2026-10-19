<?php

namespace App\Services;

use Kreait\Firebase\Contract\Auth;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

class FirebaseIdentityVerifier
{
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
                || $claims->get('email_verified') !== true || ($firebase['sign_in_provider'] ?? null) !== 'google.com') {
                throw new \UnexpectedValueException('A verified Google identity is required.');
            }
            if ($this->auth->getUser($uid)->disabled) {
                throw new \UnexpectedValueException('Account disabled.');
            }
            $name = $claims->get('name');
            return ['uid' => $uid, 'email' => mb_strtolower($email), 'name' => is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 100) : 'Grower'];
        } catch (\Throwable) {
            // Never log ID tokens, credential content or provider exceptions.
            throw new UnauthorizedHttpException('Bearer', 'Google sign-in could not be verified. Please try signing in again.');
        }
    }
}
