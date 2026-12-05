<?php

declare(strict_types=1);

namespace Tests\Monetization\Account\Application\UseCase\Command\ProvisionMonetizationAccount;

use Illuminate\Contracts\Container\BindingResolutionException;
use Mockery;
use Source\Monetization\Account\Application\Exception\MonetizationAccountAlreadyExistsException;
use Source\Monetization\Account\Application\UseCase\Command\ProvisionMonetizationAccount\ProvisionMonetizationAccountInput;
use Source\Monetization\Account\Application\UseCase\Command\ProvisionMonetizationAccount\ProvisionMonetizationAccountInterface;
use Source\Monetization\Account\Application\UseCase\Command\ProvisionMonetizationAccount\ProvisionMonetizationAccountOutput;
use Source\Monetization\Account\Domain\Entity\MonetizationAccount;
use Source\Monetization\Account\Domain\Factory\MonetizationAccountFactoryInterface;
use Source\Monetization\Account\Domain\Repository\MonetizationAccountRepositoryInterface;
use Source\Monetization\Account\Domain\ValueObject\Capability;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class ProvisionMonetizationAccountTest extends TestCase
{
    /**
     * 正常系: 正しくMonetizationAccountを作成できること
     *
     * @throws MonetizationAccountAlreadyExistsException
     * @throws BindingResolutionException
     */
    public function testProcess(): void
    {
        $accountIdentifier = new AccountIdentifier(StrTestHelper::generateUuid());
        $monetizationAccountIdentifier = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());

        $input = new ProvisionMonetizationAccountInput($accountIdentifier);
        $output = new ProvisionMonetizationAccountOutput();

        $expectedAccount = new MonetizationAccount(
            $monetizationAccountIdentifier,
            $accountIdentifier,
            [Capability::PURCHASE],
            null,
            null,
        );

        $repository = Mockery::mock(MonetizationAccountRepositoryInterface::class);
        $repository->shouldReceive('findByAccountIdentifier')
            ->with($accountIdentifier)
            ->once()
            ->andReturn(null);

        $factory = Mockery::mock(MonetizationAccountFactoryInterface::class);
        $factory->shouldReceive('create')
            ->with($accountIdentifier)
            ->once()
            ->andReturn($expectedAccount);

        $repository->shouldReceive('createIfMissing')
            ->with($expectedAccount)
            ->once()
            ->andReturn(true);

        $this->app()->instance(MonetizationAccountFactoryInterface::class, $factory);
        $this->app()->instance(MonetizationAccountRepositoryInterface::class, $repository);
        $useCase = $this->app()->make(ProvisionMonetizationAccountInterface::class);
        $useCase->process($input, $output);

        $result = $output->toArray();
        $this->assertSame((string) $monetizationAccountIdentifier, $result['monetizationAccountIdentifier']);
        $this->assertSame((string) $accountIdentifier, $result['accountIdentifier']);
        $this->assertSame(['purchase'], $result['capabilities']);
    }

    public function testEnsureExistsCreatesAnEmptyAccount(): void
    {
        $accountIdentifier = new AccountIdentifier(StrTestHelper::generateUuid());
        $account = new MonetizationAccount(
            new MonetizationAccountIdentifier(StrTestHelper::generateUuid()),
            $accountIdentifier,
            [],
            null,
            null,
        );
        $factory = Mockery::mock(MonetizationAccountFactoryInterface::class);
        $factory->shouldReceive('create')->with($accountIdentifier)->once()->andReturn($account);
        $repository = Mockery::mock(MonetizationAccountRepositoryInterface::class);
        $repository->shouldReceive('findByAccountIdentifier')->with($accountIdentifier)->once()->andReturn(null);
        $repository->shouldReceive('createIfMissing')->with($account)->once()->andReturn(true);
        $this->app()->instance(MonetizationAccountFactoryInterface::class, $factory);
        $this->app()->instance(MonetizationAccountRepositoryInterface::class, $repository);

        $this->app()->make(ProvisionMonetizationAccountInterface::class)->ensureExists($accountIdentifier);
    }

    public function testEnsureExistsPreservesAnExistingAccount(): void
    {
        $accountIdentifier = new AccountIdentifier(StrTestHelper::generateUuid());
        $account = new MonetizationAccount(
            new MonetizationAccountIdentifier(StrTestHelper::generateUuid()),
            $accountIdentifier,
            [],
            null,
            null,
        );
        $factory = Mockery::mock(MonetizationAccountFactoryInterface::class);
        $factory->shouldNotReceive('create');
        $repository = Mockery::mock(MonetizationAccountRepositoryInterface::class);
        $repository->shouldReceive('findByAccountIdentifier')->with($accountIdentifier)->once()->andReturn($account);
        $repository->shouldNotReceive('createIfMissing');
        $this->app()->instance(MonetizationAccountFactoryInterface::class, $factory);
        $this->app()->instance(MonetizationAccountRepositoryInterface::class, $repository);

        $this->app()->make(ProvisionMonetizationAccountInterface::class)->ensureExists($accountIdentifier);
    }

    /**
     * 異常系: すでに存在するMonetizationAccountを作成しようとした場合、例外がスローされること
     *
     * @throws BindingResolutionException
     */
    public function testProcessThrowsExceptionWhenAccountAlreadyExists(): void
    {
        $accountIdentifier = new AccountIdentifier(StrTestHelper::generateUuid());
        $monetizationAccountIdentifier = new MonetizationAccountIdentifier(StrTestHelper::generateUuid());

        $input = new ProvisionMonetizationAccountInput($accountIdentifier);
        $output = new ProvisionMonetizationAccountOutput();

        $existingAccount = new MonetizationAccount(
            $monetizationAccountIdentifier,
            $accountIdentifier,
            [],
            null,
            null,
        );

        $repository = Mockery::mock(MonetizationAccountRepositoryInterface::class);
        $repository->shouldReceive('findByAccountIdentifier')
            ->with($accountIdentifier)
            ->once()
            ->andReturn($existingAccount);
        $repository->shouldNotReceive('createIfMissing');

        $factory = Mockery::mock(MonetizationAccountFactoryInterface::class);
        $factory->shouldNotReceive('create');

        $this->expectException(MonetizationAccountAlreadyExistsException::class);

        $this->app()->instance(MonetizationAccountRepositoryInterface::class, $repository);
        $useCase = $this->app()->make(ProvisionMonetizationAccountInterface::class);
        $useCase->process($input, $output);
    }
}
