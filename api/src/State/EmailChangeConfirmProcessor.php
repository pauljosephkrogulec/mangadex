<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\EmailChange;
use App\Exception\ConflictException;
use App\Security\AccountTokenManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Applique le changement d'email une fois la nouvelle adresse confirmée (issue #41).
 *
 * @implements ProcessorInterface<EmailChange, null>
 */
final readonly class EmailChangeConfirmProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private AccountTokenManager $tokens,
        private EntityManagerInterface $entityManager,
        private TranslatorInterface $translator,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        [$user, $newEmail] = $this->tokens->verify(AccountTokenManager::CHANGE_EMAIL, $data->token);
        if ($this->security->getUser()?->getUserIdentifier() !== $user->getUserIdentifier()) {
            throw $this->tokens->invalidToken();
        }

        $user->setEmail($newEmail);
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            // Adresse prise par un autre compte depuis la demande : seul l'index unique le garantit.
            throw new ConflictException($this->translator->trans('user.email.taken', domain: 'validators'), $exception);
        }

        return null;
    }
}
