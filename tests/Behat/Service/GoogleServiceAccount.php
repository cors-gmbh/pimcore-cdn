<?php

declare(strict_types=1);

/*
 * CORS GmbH
 *
 * This source file is available under the MIT license
 *
 * Full copyright and license information is available in
 * LICENSE.md which is distributed with this source code.
 *
 * @copyright  Copyright (c) CORS GmbH (https://www.cors.gmbh)
 * @license    https://opensource.org/license/mit MIT
 */

namespace CORS\Bundle\CdnBundle\Tests\Behat\Service;

/**
 * A service account key file as Google hands it out (GOOGLE_APPLICATION_CREDENTIALS), with an RSA key generated for the
 * scenario, so Google's auth library signs a real JWT assertion with it.
 */
final class GoogleServiceAccount
{
    private ?string $publicKey = null;

    public function __construct(
        private ScenarioFiles $files,
    ) {
    }

    public function createKeyFile(string $email): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        if (false === $key || !openssl_pkey_export($key, $privateKey)) {
            throw new \RuntimeException('Could not generate an RSA key: ' . openssl_error_string());
        }

        $details = openssl_pkey_get_details($key);
        $this->publicKey = is_array($details) && is_string($details['key'] ?? null) ? $details['key'] : null;

        return $this->files->write('google-service-account.json', json_encode([
            'type' => 'service_account',
            'project_id' => 'behat-project',
            'private_key_id' => 'behat-key',
            'private_key' => $privateKey,
            'client_email' => $email,
            'client_id' => '100000000000000000000',
            'auth_uri' => 'https://accounts.google.com/o/oauth2/auth',
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
    }

    public function publicKey(): string
    {
        return $this->publicKey ?? throw new \LogicException('The scenario created no service account key.');
    }
}
