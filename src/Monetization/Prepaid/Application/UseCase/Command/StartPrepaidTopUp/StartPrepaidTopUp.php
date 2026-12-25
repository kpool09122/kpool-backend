<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp;

use DateTimeImmutable;
use Source\Account\Account\Domain\Repository\AccountSnapshotRepositoryInterface;
use Source\Account\Account\Domain\ValueObject\AccountSnapshotStatus;
use Source\Account\Principal\Application\Service\PrincipalReachabilityInterface;
use Source\Identity\Application\Service\StepUpAuthenticationStorageServiceInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Identity\Domain\ValueObject\StepUpAuthenticationScope;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Repository\PaymentMethodRepositoryInterface;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodStatus;
use Source\Monetization\Prepaid\Application\Exception\ApprovedSnapshotRequiredException;
use Source\Monetization\Prepaid\Application\Exception\PrepaidTopUpGatewayException;
use Source\Monetization\Prepaid\Application\Exception\TopUpAmountOutOfRangeException;
use Source\Monetization\Prepaid\Application\Exception\TopUpConfigurationException;
use Source\Monetization\Prepaid\Application\Exception\TopUpIdempotencyConflictException;
use Source\Monetization\Prepaid\Application\Service\PrepaidTopUpGatewayInterface;
use Source\Monetization\Prepaid\Application\Service\TopUpAmountLimits;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\Repository\PrepaidTopUpRepositoryInterface;
use Source\Monetization\Prepaid\Domain\ValueObject\PrepaidTopUpIdentifier;
use Source\Monetization\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Monetization\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Monetization\Principal\Domain\ValueObject\Action;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Monetization\Principal\Domain\ValueObject\Resource;
use Source\Monetization\Principal\Domain\ValueObject\ResourceType;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Source\Monetization\Shared\Exception\InvalidPaymentMethodException;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;

readonly class StartPrepaidTopUp implements StartPrepaidTopUpInterface
{
    public function __construct(
        private MonetizationAccountRepositoryInterface $monetizationAccountRepository,
        private PrincipalRepositoryInterface $principalRepository,
        private PrincipalReachabilityInterface $principalReachability,
        private PolicyEvaluatorInterface $policyEvaluator,
        private StepUpAuthenticationStorageServiceInterface $stepUpAuthenticationStorageService,
        private PaymentMethodRepositoryInterface $paymentMethodRepository,
        private AccountSnapshotRepositoryInterface $accountSnapshotRepository,
        private PrepaidTopUpRepositoryInterface $prepaidTopUpRepository,
        private PrepaidTopUpGatewayInterface $prepaidTopUpGateway,
        private UuidGeneratorInterface $uuidGenerator,
        private TopUpAmountLimits $topUpAmountLimits,
    ) {
    }

    /**
     * @throws UnauthorizedException
     * @throws StepUpAuthenticationRequiredException
     * @throws InvalidPaymentMethodException
     * @throws ApprovedSnapshotRequiredException
     * @throws TopUpIdempotencyConflictException
     * @throws TopUpAmountOutOfRangeException
     * @throws TopUpConfigurationException
     * @throws PrepaidTopUpGatewayException
     */
    public function process(StartPrepaidTopUpInputPort $input, StartPrepaidTopUpOutputPort $output): void
    {
        $account = $this->monetizationAccountRepository->findByAccountIdentifier($input->accountIdentifier());
        $principal = $this->principalRepository->findById($input->operatorPrincipalIdentifier());
        if ($account === null || $principal === null || $principal->status() !== PrincipalStatus::ACTIVE
            || (string) $principal->accountIdentifier() !== (string) $account->accountIdentifier()
            || ! $this->principalReachability->canAccess($principal->identityIdentifier(), $account->accountIdentifier())
            || ! $this->policyEvaluator->evaluate($principal, Action::PREPAID_TOP_UP_CREATE, new Resource(ResourceType::PREPAID_TOP_UP, $account->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $this->stepUpAuthenticationStorageService->requireValid($principal->identityIdentifier(), StepUpAuthenticationScope::RECENT_AUTHENTICATION);
        $topUp = $this->prepaidTopUpRepository->findByKey($account->accountIdentifier(), $input->idempotencyKey());
        if ($topUp !== null && ! $topUp->matches($input->paymentMethodIdentifier(), $input->money())) {
            throw new TopUpIdempotencyConflictException();
        }
        $method = $this->paymentMethodRepository->findById($input->paymentMethodIdentifier());
        $customer = $account->stripeCustomerId();
        if ($method === null || $customer === null || $method->status() !== PaymentMethodStatus::ACTIVE
            || (string) $method->monetizationAccountIdentifier() !== (string) $account->monetizationAccountIdentifier()) {
            throw new InvalidPaymentMethodException();
        }
        $created = false;
        if ($topUp === null) {
            $this->topUpAmountLimits->validate($input->money());
            $snapshot = $this->accountSnapshotRepository->findCurrent($account->accountIdentifier());
            if ($snapshot === null || $snapshot->status() !== AccountSnapshotStatus::APPROVED
                || (string) $snapshot->accountIdentifier() !== (string) $account->accountIdentifier()) {
                throw new ApprovedSnapshotRequiredException();
            }
            $candidate = new PrepaidTopUp(
                new PrepaidTopUpIdentifier($this->uuidGenerator->generate()),
                $account->accountIdentifier(),
                $account->monetizationAccountIdentifier(),
                $method->paymentMethodIdentifier(),
                $input->money(),
                $input->idempotencyKey(),
                $snapshot->snapshotIdentifier(),
                $customer,
                $method->externalPaymentMethodId(),
                new DateTimeImmutable(),
            );
            $topUp = $this->prepaidTopUpRepository->createOrFind($candidate);
            $created = (string) $topUp->topUpIdentifier() === (string) $candidate->topUpIdentifier();
            if (! $topUp->matches($input->paymentMethodIdentifier(), $input->money())) {
                throw new TopUpIdempotencyConflictException();
            }
        }
        if ((string) $topUp->paymentCustomerId() !== (string) $customer
            || (string) $topUp->externalPaymentMethodId() !== (string) $method->externalPaymentMethodId()) {
            throw new InvalidPaymentMethodException();
        }
        $result = $this->prepaidTopUpGateway->startOrResume($topUp);
        $this->prepaidTopUpRepository->recordPaymentIntent($topUp->topUpIdentifier(), $result->paymentIntentId);
        $output->setTopUp($topUp, $result, $created);
    }
}
