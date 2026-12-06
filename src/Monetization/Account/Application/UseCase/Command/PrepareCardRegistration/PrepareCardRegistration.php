<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\UseCase\Command\PrepareCardRegistration;

use Source\Account\Principal\Application\Service\PrincipalReachabilityInterface;
use Source\Identity\Application\Service\StepUpAuthenticationStorageServiceInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Identity\Domain\ValueObject\StepUpAuthenticationScope;
use Source\Monetization\Account\Application\Exception\CardGatewayException;
use Source\Monetization\Account\Application\Exception\CardRegistrationRejectedException;
use Source\Monetization\Account\Application\Service\CardGatewayInterface;
use Source\Monetization\Account\Application\Service\VerifiedCard;
use Source\Monetization\Account\Domain\Exception\PaymentCustomerAlreadyLinkedException;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Repository\PaymentMethodRepositoryInterface;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodStatus;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodType;
use Source\Monetization\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Monetization\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Monetization\Principal\Domain\ValueObject\Action;
use Source\Monetization\Principal\Domain\ValueObject\Resource;
use Source\Monetization\Principal\Domain\ValueObject\ResourceType;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;

readonly class PrepareCardRegistration implements PrepareCardRegistrationInterface
{
    public function __construct(
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private PrincipalRepositoryInterface $principalRepository,
        private PrincipalReachabilityInterface $principalReachability,
        private PolicyEvaluatorInterface $policyEvaluator,
        private StepUpAuthenticationStorageServiceInterface $stepUpAuthenticationStorageService,
        private CardGatewayInterface $cardGateway,
        private PaymentMethodRepositoryInterface $paymentMethodRepository,
    ) {
    }

    /**
     * @throws UnauthorizedException
     * @throws StepUpAuthenticationRequiredException
     * @throws CardGatewayException
     * @throws CardRegistrationRejectedException
     * @throws PaymentCustomerAlreadyLinkedException
     */
    public function process(PrepareCardRegistrationInputPort $input, PrepareCardRegistrationOutputPort $output): void
    {
        $account = $this->monetizationAccountRepository->findByAccountIdentifier($input->accountIdentifier());
        if ($account === null) {
            throw new UnauthorizedException();
        }
        $principal = $this->principalRepository->findById($input->operatorPrincipalIdentifier());
        if ($principal === null
            || (string) $principal->accountIdentifier() !== (string) $account->accountIdentifier()
            || ! $this->principalReachability->canAccess($principal->identityIdentifier(), $account->accountIdentifier())
            || ! $this->policyEvaluator->evaluate($principal, Action::CARD_REGISTRATION_PREPARE, new Resource(ResourceType::PAYMENT_METHOD, $account->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $identityIdentifier = $principal->identityIdentifier();
        $this->stepUpAuthenticationStorageService->requireValid($identityIdentifier, StepUpAuthenticationScope::RECENT_AUTHENTICATION);
        $paymentMethodId = $input->externalPaymentMethodId();
        $card = $this->cardGateway->getUnattachedCard($paymentMethodId);
        $customerId = $account->stripeCustomerId();
        if ($customerId === null) {
            $customerId = $this->cardGateway->createCustomer($account->monetizationAccountIdentifier());
            $account->linkStripeCustomer($customerId);
            $this->monetizationAccountRepository->save($account);
        } elseif ($this->isAlreadyRegistered($account->monetizationAccountIdentifier(), $customerId, $card)) {
            $output->markAlreadyRegistered();

            return;
        }
        $output->setPreparation($this->cardGateway->prepareRegistration($customerId, $paymentMethodId));
    }

    /** @throws CardGatewayException */
    private function isAlreadyRegistered(MonetizationAccountIdentifier $accountId, PaymentCustomerId $customerId, VerifiedCard $card): bool
    {
        if ($card->fingerprint === null) {
            return false;
        }

        foreach ($this->paymentMethodRepository->findByMonetizationAccountId($accountId) as $method) {
            $last4 = $method->meta()?->last4();
            if ($method->type() !== PaymentMethodType::CARD || $method->status() !== PaymentMethodStatus::ACTIVE
                || ($last4 !== null && $last4 !== $card->meta->last4())) {
                continue;
            }

            $candidate = $this->cardGateway->findAttachedCard($customerId, $method->externalPaymentMethodId());
            if ($candidate?->fingerprint === $card->fingerprint) {
                return true;
            }
        }

        return false;
    }
}
