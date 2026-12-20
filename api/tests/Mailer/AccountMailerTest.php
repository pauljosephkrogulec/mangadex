<?php

declare(strict_types=1);

namespace App\Tests\Mailer;

use App\Entity\User;
use App\Mailer\AccountMailer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Rendu des emails du compte, en HTML et en texte (issue #43).
 */
final class AccountMailerTest extends KernelTestCase
{
    /** Le `&` doit être échappé en HTML, mais pas dans le texte. */
    private const string URL = 'https://manga.example/page?id=1&token=abc';

    /**
     * @return iterable<string, array{callable(AccountMailer, User): void, string, string, string, string|null}>
     */
    public static function emails(): iterable
    {
        $verification = static fn (AccountMailer $mailer, User $user) => $mailer->sendVerification($user, self::URL);
        $change = static fn (AccountMailer $mailer, User $user) => $mailer->sendEmailChange($user, 'new@example.com', self::URL);
        $notice = static fn (AccountMailer $mailer, User $user) => $mailer->sendEmailChangeNotice($user, 'new@example.com');

        yield 'inscription, fr' => [$verification, 'fr', 'guts@example.com', 'Confirme ton adresse email', 'Activer mon compte'];
        yield 'inscription, en' => [$verification, 'en', 'guts@example.com', 'Confirm your email address', 'Activate my account'];
        yield 'nouvelle adresse, fr' => [$change, 'fr', 'new@example.com', 'Confirme ta nouvelle adresse email', 'Confirmer cette adresse'];
        yield 'nouvelle adresse, en' => [$change, 'en', 'new@example.com', 'Confirm your new email address', 'Confirm this address'];
        yield 'avertissement, fr' => [$notice, 'fr', 'guts@example.com', "Demande de changement d'adresse email", null];
        yield 'avertissement, en' => [$notice, 'en', 'guts@example.com', 'Email address change requested', null];
        // Langue du message, et non celle en cours : le worker n'a pas de requête.
        yield 'mot de passe, fr' => [static fn (AccountMailer $mailer, User $user) => $mailer->sendPasswordReset($user, self::URL, 'fr'), 'en', 'guts@example.com', 'Réinitialise ton mot de passe', 'Choisir un mot de passe'];
        yield 'mot de passe, en' => [static fn (AccountMailer $mailer, User $user) => $mailer->sendPasswordReset($user, self::URL, 'en'), 'fr', 'guts@example.com', 'Reset your password', 'Choose a password'];
    }

    /**
     * @param callable(AccountMailer, User): void $send
     */
    #[DataProvider('emails')]
    public function testTheEmailIsRenderedInHtmlAndText(callable $send, string $currentLocale, string $to, string $subject, ?string $action): void
    {
        $email = $this->send($send, $currentLocale);
        $html = (string) $email->getHtmlBody();
        $text = (string) $email->getTextBody();

        self::assertSame($to, $email->getTo()[0]->getAddress());
        self::assertSame($subject, $email->getSubject());
        $page = new Crawler($html);
        self::assertSame($subject, $page->filter('h1')->text());

        $links = $page->filter('a')->extract(['href']);
        if (null === $action) {
            self::assertSame([], $links);
            self::assertStringContainsString('new@example.com', $html);
            self::assertStringContainsString('new@example.com', $text);
        } else {
            // Le bouton, puis le même lien en clair.
            self::assertSame([self::URL, self::URL], $links);
            self::assertSame($action, $page->filter('a')->first()->text());
            self::assertStringContainsString("\n".self::URL."\n", $text);
        }

        foreach ([$page->filter('body')->text(), $text] as $content) {
            self::assertStringContainsString('guts', $content);
            // Ni paramètre oublié, ni clé de traduction manquante.
            self::assertDoesNotMatchRegularExpression('/%\w+%|\b(greeting|button_fallback|\w+\.(intro|action|outro))\b/', $content);
        }
    }

    public function testStylesAreInlined(): void
    {
        $email = $this->send(static fn (AccountMailer $mailer, User $user) => $mailer->sendVerification($user, self::URL), 'fr');

        $button = new Crawler((string) $email->getHtmlBody())->filter('.button a');

        self::assertStringContainsString('display: inline-block', (string) $button->attr('style'));
    }

    /**
     * La nouvelle adresse est saisie par l'utilisateur, et affichée dans l'email envoyé à l'ancienne.
     */
    public function testValuesAreEscapedInHtml(): void
    {
        $email = $this->send(static fn (AccountMailer $mailer, User $user) => $mailer->sendEmailChangeNotice($user, '"<b>x</b>"@example.com'), 'fr');

        self::assertStringNotContainsString('<b>', (string) $email->getHtmlBody());
        self::assertStringContainsString('"<b>x</b>"@example.com', (string) $email->getTextBody());
    }

    /**
     * @param callable(AccountMailer, User): void $send
     */
    private function send(callable $send, string $currentLocale): Email
    {
        $container = self::getContainer();
        $user = new User()->setUsername('guts')->setEmail('guts@example.com');

        $container->get(LocaleSwitcher::class)->runWithLocale(
            $currentLocale,
            static fn () => $send($container->get(AccountMailer::class), $user),
        );

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }
}
