<?php

declare(strict_types=1);

namespace Application\Providers\Monetization;

use Illuminate\Support\ServiceProvider;
use Source\Monetization\Account\Application\Service\CardGatewayInterface;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLink;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkInterface;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSeller;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSellerInterface;
use Source\Monetization\Account\Domain\Factory\MonetizationAccountFactoryInterface;
use Source\Monetization\Account\Domain\Factory\PaymentMethodArchiveFactoryInterface;
use Source\Monetization\Account\Domain\Factory\PaymentMethodFactoryInterface;
use Source\Monetization\Account\Domain\Factory\PayoutAccountFactoryInterface;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Repository\PaymentMethodArchiveRepositoryInterface;
use Source\Monetization\Account\Domain\Repository\PaymentMethodRepositoryInterface;
use Source\Monetization\Account\Domain\Repository\PayoutAccountRepositoryInterface;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\Service\PaymentMethodMetaResolverInterface;
use Source\Monetization\Account\Infrastructure\Factory\MonetizationAccountFactory;
use Source\Monetization\Account\Infrastructure\Factory\PaymentMethodArchiveFactory;
use Source\Monetization\Account\Infrastructure\Factory\PaymentMethodFactory;
use Source\Monetization\Account\Infrastructure\Factory\PayoutAccountFactory;
use Source\Monetization\Account\Infrastructure\Repository\MonetizationAccountRepository;
use Source\Monetization\Account\Infrastructure\Repository\PaymentMethodArchiveRepository;
use Source\Monetization\Account\Infrastructure\Repository\PaymentMethodRepository;
use Source\Monetization\Account\Infrastructure\Repository\PayoutAccountRepository;
use Source\Monetization\Account\Infrastructure\Service\CardGateway;
use Source\Monetization\Account\Infrastructure\Service\ConnectGateway;
use Source\Monetization\Account\Infrastructure\Service\PaymentMethodMetaResolver;
use Source\Monetization\Billing\Domain\Factory\InvoiceFactoryInterface;
use Source\Monetization\Billing\Domain\Repository\InvoiceRepositoryInterface;
use Source\Monetization\Billing\Domain\Service\TaxDocumentPolicyService;
use Source\Monetization\Billing\Domain\Service\TaxDocumentPolicyServiceInterface;
use Source\Monetization\Billing\Infrastructure\Factory\InvoiceFactory;
use Source\Monetization\Billing\Infrastructure\Repository\InvoiceRepository;
use Source\Monetization\Payment\Domain\Factory\PaymentFactoryInterface;
use Source\Monetization\Payment\Domain\Repository\PaymentRepositoryInterface;
use Source\Monetization\Payment\Domain\Service\PaymentGatewayInterface;
use Source\Monetization\Payment\Infrastructure\Factory\PaymentFactory;
use Source\Monetization\Payment\Infrastructure\Repository\PaymentRepository;
use Source\Monetization\Payment\Infrastructure\Service\PaymentGateway;
use Source\Monetization\Prepaid\Application\Service\PrepaidTopUpGatewayInterface;
use Source\Monetization\Prepaid\Application\Service\TopUpAmountLimits;
use Source\Monetization\Prepaid\Domain\Repository\PrepaidTopUpRepositoryInterface;
use Source\Monetization\Prepaid\Infrastructure\Repository\PrepaidTopUpRepository;
use Source\Monetization\Prepaid\Infrastructure\Service\PrepaidTopUpGateway;
use Source\Monetization\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Monetization\Principal\Application\Service\MonetizationContextServiceInterface;
use Source\Monetization\Principal\Application\Service\ReachablePrincipalGroupManagerInterface;
use Source\Monetization\Principal\Domain\Factory\PolicyFactoryInterface;
use Source\Monetization\Principal\Domain\Factory\PrincipalFactoryInterface;
use Source\Monetization\Principal\Domain\Factory\PrincipalGroupFactoryInterface;
use Source\Monetization\Principal\Domain\Factory\RoleFactoryInterface;
use Source\Monetization\Principal\Domain\Repository\PolicyRepositoryInterface;
use Source\Monetization\Principal\Domain\Repository\PrincipalGroupRepositoryInterface;
use Source\Monetization\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Monetization\Principal\Domain\Repository\RoleRepositoryInterface;
use Source\Monetization\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Monetization\Principal\Infrastructure\Factory\PolicyFactory;
use Source\Monetization\Principal\Infrastructure\Factory\PrincipalFactory;
use Source\Monetization\Principal\Infrastructure\Factory\PrincipalGroupFactory;
use Source\Monetization\Principal\Infrastructure\Factory\RoleFactory;
use Source\Monetization\Principal\Infrastructure\Repository\PolicyRepository;
use Source\Monetization\Principal\Infrastructure\Repository\PrincipalGroupRepository;
use Source\Monetization\Principal\Infrastructure\Repository\PrincipalRepository;
use Source\Monetization\Principal\Infrastructure\Repository\RoleRepository;
use Source\Monetization\Principal\Infrastructure\Service\AccountMembershipService;
use Source\Monetization\Principal\Infrastructure\Service\MonetizationContextService;
use Source\Monetization\Principal\Infrastructure\Service\PolicyEvaluator;
use Source\Monetization\Principal\Infrastructure\Service\ReachablePrincipalGroupManager;
use Source\Monetization\Settlement\Application\UseCase\Command\ExecuteTransfer\ExecuteTransfer;
use Source\Monetization\Settlement\Application\UseCase\Command\ExecuteTransfer\ExecuteTransferInterface;
use Source\Monetization\Settlement\Domain\Factory\SettlementBatchFactoryInterface;
use Source\Monetization\Settlement\Domain\Factory\TransferFactoryInterface;
use Source\Monetization\Settlement\Domain\Repository\SettlementBatchRepositoryInterface;
use Source\Monetization\Settlement\Domain\Repository\SettlementScheduleRepositoryInterface;
use Source\Monetization\Settlement\Domain\Repository\TransferRepositoryInterface;
use Source\Monetization\Settlement\Domain\Service\FeeCalculatorService;
use Source\Monetization\Settlement\Domain\Service\FeeCalculatorServiceInterface;
use Source\Monetization\Settlement\Domain\Service\SettlementService;
use Source\Monetization\Settlement\Domain\Service\SettlementServiceInterface;
use Source\Monetization\Settlement\Domain\Service\TransferGatewayInterface;
use Source\Monetization\Settlement\Infrastructure\Factory\SettlementBatchFactory;
use Source\Monetization\Settlement\Infrastructure\Factory\TransferFactory;
use Source\Monetization\Settlement\Infrastructure\Repository\SettlementBatchRepository;
use Source\Monetization\Settlement\Infrastructure\Repository\SettlementScheduleRepository;
use Source\Monetization\Settlement\Infrastructure\Repository\TransferRepository;
use Source\Monetization\Settlement\Infrastructure\Service\TransferGateway;
use Source\Monetization\Shared\Service\PaymentMatcherService;
use Source\Monetization\Shared\Service\PaymentMatcherServiceInterface;

class DomainServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->singleton(PrepaidTopUpRepositoryInterface::class, PrepaidTopUpRepository::class);
        $this->app->singleton(PrepaidTopUpGatewayInterface::class, PrepaidTopUpGateway::class);
        $this->app->singleton(TopUpAmountLimits::class, static function (): TopUpAmountLimits {
            $minimum = filter_var(config('prepaid.minimum_top_up_cents'), FILTER_VALIDATE_INT);
            $maximum = filter_var(config('prepaid.maximum_top_up_cents'), FILTER_VALIDATE_INT);

            return new TopUpAmountLimits($minimum === false ? null : $minimum, $maximum === false ? null : $maximum);
        });
        $this->app->singleton(CardGatewayInterface::class, CardGateway::class);
        $this->app->singleton(PaymentMethodArchiveFactoryInterface::class, PaymentMethodArchiveFactory::class);
        $this->app->singleton(PaymentMethodArchiveRepositoryInterface::class, PaymentMethodArchiveRepository::class);

        $this->app->singleton(MonetizationContextServiceInterface::class, MonetizationContextService::class);
        $this->app->singleton(AccountMembershipServiceInterface::class, AccountMembershipService::class);
        $this->app->singleton(PrincipalFactoryInterface::class, PrincipalFactory::class);
        $this->app->singleton(PrincipalRepositoryInterface::class, PrincipalRepository::class);
        $this->app->singleton(PrincipalGroupFactoryInterface::class, PrincipalGroupFactory::class);
        $this->app->singleton(PrincipalGroupRepositoryInterface::class, PrincipalGroupRepository::class);
        $this->app->singleton(RoleFactoryInterface::class, RoleFactory::class);
        $this->app->singleton(RoleRepositoryInterface::class, RoleRepository::class);
        $this->app->singleton(PolicyFactoryInterface::class, PolicyFactory::class);
        $this->app->singleton(PolicyRepositoryInterface::class, PolicyRepository::class);
        $this->app->singleton(PolicyEvaluatorInterface::class, PolicyEvaluator::class);

        $this->app->singleton(ReachablePrincipalGroupManagerInterface::class, ReachablePrincipalGroupManager::class);

        // Account
        $this->app->singleton(MonetizationAccountFactoryInterface::class, MonetizationAccountFactory::class);
        $this->app->singleton(MonetizationAccountRepositoryInterface::class, MonetizationAccountRepository::class);
        $this->app->singleton(PayoutAccountFactoryInterface::class, PayoutAccountFactory::class);
        $this->app->singleton(PayoutAccountRepositoryInterface::class, PayoutAccountRepository::class);
        $this->app->singleton(PaymentMethodFactoryInterface::class, PaymentMethodFactory::class);
        $this->app->singleton(PaymentMethodRepositoryInterface::class, PaymentMethodRepository::class);
        $this->app->singleton(ConnectGatewayInterface::class, ConnectGateway::class);
        $this->app->singleton(PaymentMethodMetaResolverInterface::class, PaymentMethodMetaResolver::class);
        $this->app->singleton(OnboardSellerInterface::class, OnboardSeller::class);
        $this->app->singleton(CreateBankAccountManagementLinkInterface::class, CreateBankAccountManagementLink::class);

        // Payment
        $this->app->singleton(PaymentFactoryInterface::class, PaymentFactory::class);
        $this->app->singleton(PaymentRepositoryInterface::class, PaymentRepository::class);
        $this->app->singleton(PaymentGatewayInterface::class, PaymentGateway::class);
        $this->app->singleton(PaymentMatcherServiceInterface::class, PaymentMatcherService::class);

        // Billing
        $this->app->singleton(TaxDocumentPolicyServiceInterface::class, TaxDocumentPolicyService::class);
        $this->app->singleton(InvoiceFactoryInterface::class, InvoiceFactory::class);
        $this->app->singleton(InvoiceRepositoryInterface::class, InvoiceRepository::class);

        // Settlement
        $this->app->singleton(SettlementScheduleRepositoryInterface::class, SettlementScheduleRepository::class);
        $this->app->singleton(SettlementBatchRepositoryInterface::class, SettlementBatchRepository::class);
        $this->app->singleton(TransferRepositoryInterface::class, TransferRepository::class);
        $this->app->singleton(SettlementBatchFactoryInterface::class, SettlementBatchFactory::class);
        $this->app->singleton(TransferFactoryInterface::class, TransferFactory::class);
        $this->app->singleton(FeeCalculatorServiceInterface::class, FeeCalculatorService::class);
        $this->app->singleton(SettlementServiceInterface::class, SettlementService::class);
        $this->app->singleton(TransferGatewayInterface::class, TransferGateway::class);
        $this->app->singleton(ExecuteTransferInterface::class, ExecuteTransfer::class);
    }
}
