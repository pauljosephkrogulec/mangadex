<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\User;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Emails liés au compte, en HTML et en texte (issue #43). Textes : translations/emails.*.yaml,
 * mise en page : templates/emails/.
 *
 * Le rendu se fait dans le worker, après la mise en file d'attente. Le message emporte donc sa langue,
 * et uniquement des textes : l'entité User n'a pas à être copiée dans la file.
 */
final readonly class AccountMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    public function sendVerification(User $user, string $url): void
    {
        $this->send('verify_email', $user, (string) $user->getEmail(), $url);
    }

    /**
     * @param string $locale langue de la demande : ce message est envoyé par le worker, qui n'a pas de requête
     */
    public function sendPasswordReset(User $user, string $url, string $locale): void
    {
        $this->send('reset_password', $user, (string) $user->getEmail(), $url, locale: $locale);
    }

    public function sendEmailChange(User $user, string $newEmail, string $url): void
    {
        $this->send('change_email', $user, $newEmail, $url);
    }

    /**
     * Avertit l'adresse actuelle. Sans lien : celui de confirmation ne part qu'à la nouvelle.
     */
    public function sendEmailChangeNotice(User $user, string $newEmail): void
    {
        $this->send('change_email_notice', $user, (string) $user->getEmail(), parameters: ['%email%' => $newEmail]);
    }

    /**
     * @param string                $key        clé des textes dans translations/emails.*.yaml
     * @param string|null           $url        lien du bouton, s'il y en a un
     * @param array<string, string> $parameters
     */
    private function send(string $key, User $user, string $to, ?string $url = null, array $parameters = [], ?string $locale = null): void
    {
        $locale ??= $this->localeSwitcher->getLocale();
        $username = (string) $user->getUsername();

        $this->mailer->send(new TemplatedEmail()
            ->to(new Address($to, $username))
            ->subject($this->translator->trans($key.'.subject', domain: 'emails', locale: $locale))
            ->locale($locale)
            ->htmlTemplate('emails/account.html.twig')
            ->textTemplate('emails/account.txt.twig')
            ->context([
                'key' => $key,
                'url' => $url,
                'parameters' => ['%username%' => $username, ...$parameters],
            ]));
    }
}
