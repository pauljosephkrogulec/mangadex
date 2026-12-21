<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require __DIR__.'/../vendor/autoload.php';

new Dotenv()->bootEnv(__DIR__.'/../.env');

// Clés JWT propres aux tests (.env.test), générées au premier lancement : rien à commiter ni à préparer en CI.
(static function (): void {
    $directory = __DIR__.'/../var/jwt-test';
    if (is_file($directory.'/private.pem') && is_file($directory.'/public.pem')) {
        return;
    }

    if (!is_dir($directory) && !mkdir($directory, 0o700, true) && !is_dir($directory)) {
        throw new RuntimeException(sprintf('Cannot create "%s".', $directory));
    }

    $passphrase = $_SERVER['JWT_PASSPHRASE'] ?? null;
    if (!is_string($passphrase) || '' === $passphrase) {
        throw new RuntimeException('JWT_PASSPHRASE must be set (.env.test).');
    }

    $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    if (false === $key
        || !openssl_pkey_export_to_file($key, $directory.'/private.pem', $passphrase)
        || false === ($details = openssl_pkey_get_details($key))
        || false === file_put_contents($directory.'/public.pem', $details['key'])
    ) {
        throw new RuntimeException('Cannot generate the JWT test keys.');
    }
})();

if ($_SERVER['APP_DEBUG']) {
    umask(0o000);
}
