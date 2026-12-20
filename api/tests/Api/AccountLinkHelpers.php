<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mime\Email;

/**
 * Liens envoyés par email pour le mot de passe et le changement d'adresse (issue #41).
 */
trait AccountLinkHelpers
{
    /**
     * Jeton du lien contenu dans l'email envoyé à cette adresse par la dernière requête.
     */
    private function tokenSentTo(string $address, string $page): string
    {
        $body = (string) $this->emailTo($address)->getTextBody();
        self::assertSame(1, preg_match('#^http://localhost/'.$page.'\?token=([\w-]+)$#m', $body, $match), $body);

        return $match[1];
    }

    private function emailTo(string $address): Email
    {
        foreach (self::getMailerMessages() as $email) {
            if ($email instanceof Email && $email->getTo()[0]->getAddress() === $address) {
                return $email;
            }
        }

        self::fail(\sprintf('Aucun email envoyé à %s.', $address));
    }

    /**
     * Relu en base : l'EntityManager du test ne voit pas les changements faits par les requêtes.
     */
    private function user(string $username = 'guts'): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
