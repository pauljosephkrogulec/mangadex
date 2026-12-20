<?php

declare(strict_types=1);

namespace App\Tests\Messenger;

use App\Message\RequestPasswordReset;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Sender\SendersLocatorInterface;
use Symfony\Component\Mime\Email;

/**
 * Les emails passent par le transport `async` (issue #41) : en test il est synchrone, et un message
 * non routé serait traité pareil sans que les autres tests le voient.
 */
final class MessageRoutingTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{object}>
     */
    public static function asyncMessages(): iterable
    {
        yield 'email' => [new SendEmailMessage(new Email())];
        yield 'mot de passe oublié' => [new RequestPasswordReset('guts@example.com', 'fr')];
    }

    #[DataProvider('asyncMessages')]
    public function testTheMessageGoesToTheAsyncTransport(object $message): void
    {
        $locator = self::getContainer()->get('messenger.senders_locator');
        self::assertInstanceOf(SendersLocatorInterface::class, $locator);

        self::assertSame(['async'], array_keys(iterator_to_array($locator->getSenders(new Envelope($message)))));
    }
}
