<?php

declare(strict_types=1);

namespace App\Tests\Mailer;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Transport;

/**
 * Le DSN documenté dans docs/deploiement.md doit passer par l'API HTTP : Render Free bloque les ports SMTP.
 */
final class BrevoTransportTest extends TestCase
{
    public function testTheDocumentedDsnUsesTheHttpApi(): void
    {
        self::assertSame('brevo+api://api.brevo.com', (string) Transport::fromDsn('brevo+api://KEY@default'));
    }
}
