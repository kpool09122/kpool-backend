<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink;

use Source\Account\Principal\Application\Service\PrincipalReachabilityInterface;
use Source\Identity\Application\Service\StepUpAuthenticationStorageServiceInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Identity\Domain\ValueObject\StepUpAuthenticationScope;
use Source\Monetization\Account\Domain\Exception\ConnectedAccountNotLinkedException;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Monetization\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Monetization\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Monetization\Principal\Domain\ValueObject\Action;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Monetization\Principal\Domain\ValueObject\Resource;
use Source\Monetization\Principal\Domain\ValueObject\ResourceType;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;

readonly class CreateBankAccountManagementLink implements CreateBankAccountManagementLinkInterface
{
    public function __construct(
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private ConnectGatewayInterface $connectGateway,
        private PrincipalRepositoryInterface $principalRepository,
        private PrincipalReachabilityInterface $principalReachability,
        private PolicyEvaluatorInterface $policyEvaluator,
        private StepUpAuthenticationStorageServiceInterface $stepUpAuthenticationStorageService,
    ) {
    }

    /**
     * @param CreateBankAccountManagementLinkInputPort $input
     * @param CreateBankAccountManagementLinkOutputPort $output
     * @return void
     * @throws UnauthorizedException
     * @throws StepUpAuthenticationRequiredException
     * @throws ConnectedAccountNotLinkedException
     * @throws StripeConnectException
     */
    public function process(CreateBankAccountManagementLinkInputPort $input, CreateBankAccountManagementLinkOutputPort $output): void
    {
        $account = $this->monetizationAccountRepository->findByAccountIdentifier($input->accountIdentifier());
        if ($account === null) {
            throw new UnauthorizedException();
        }
        $principal = $this->principalRepository->findById($input->operatorPrincipalIdentifier());
        if ($principal === null
            || $principal->status() !== PrincipalStatus::ACTIVE
            || (string) $principal->accountIdentifier() !== (string) $account->accountIdentifier()
            || ! $this->principalReachability->canAccess($principal->identityIdentifier(), $account->accountIdentifier())
            || ! $this->policyEvaluator->evaluate($principal, Action::BANK_ACCOUNT_MANAGE, new Resource(ResourceType::BANK_ACCOUNT, $account->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $this->stepUpAuthenticationStorageService->requireValid($principal->identityIdentifier(), StepUpAuthenticationScope::RECENT_AUTHENTICATION);

        $stripeConnectedAccountId = $account->stripeConnectedAccountId();

        if ($stripeConnectedAccountId === null) {
            throw new ConnectedAccountNotLinkedException();
        }
        $managementUrl = $this->connectGateway->createLoginLink($stripeConnectedAccountId);

        $output->setManagementUrl($managementUrl);
    }
}
