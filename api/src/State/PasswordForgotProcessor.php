<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\PasswordReset;
use App\Message\RequestPasswordReset;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\LocaleAwareInterface;

/**
 * Met la demande en file d'attente sans regarder si le compte existe (issue #41).
 *
 * @implements ProcessorInterface<PasswordReset, null>
 */
final readonly class PasswordForgotProcessor implements ProcessorInterface
{
    public function __construct(
        private MessageBusInterface $bus,
        private LocaleAwareInterface $translator,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        // Même normalisation que User::setEmail().
        $this->bus->dispatch(new RequestPasswordReset(mb_strtolower(mb_trim($data->email)), $this->translator->getLocale()));

        return null;
    }
}
