<?php

declare(strict_types=1);

namespace Tests\Advertisement\Principal\Infrastructure\Repository;

use Application\Models\Advertisement\Policy as PolicyEloquent;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Principal\Domain\Entity\Policy;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Condition;
use Source\Advertisement\Principal\Domain\ValueObject\ConditionClause;
use Source\Advertisement\Principal\Domain\ValueObject\ConditionKey;
use Source\Advertisement\Principal\Domain\ValueObject\ConditionOperator;
use Source\Advertisement\Principal\Domain\ValueObject\Effect;
use Source\Advertisement\Principal\Domain\ValueObject\PolicyIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Principal\Domain\ValueObject\Statement;
use Source\Advertisement\Principal\Infrastructure\Repository\PolicyRepository;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Tests\Helper\CreateAccount;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class PolicyRepositoryTest extends TestCase
{
    public function testAccountPolicyAndSystemPolicyCanShareNameWithoutLosingScope(): void
    {
        $account = new AccountIdentifier(StrTestHelper::generateUuid());
        CreateAccount::create((string) $account);
        $id = new PolicyIdentifier(StrTestHelper::generateUuid());
        $systemId = new PolicyIdentifier(StrTestHelper::generateUuid());
        $repository = new PolicyRepository();
        $repository->save(new Policy($id, 'read', [], $account));
        $repository->save(new Policy($systemId, 'read', [], null));
        self::assertSame([], $repository->findByIds([]));
        self::assertSame([], $repository->findByIds([new PolicyIdentifier(StrTestHelper::generateUuid())]));
        $policies = $repository->findByIds([$systemId, $id, $systemId, new PolicyIdentifier(StrTestHelper::generateUuid())]);
        self::assertEqualsCanonicalizing([(string) $id, (string) $systemId], array_keys($policies));
        self::assertSame((string) $id, (string) $policies[(string) $id]->policyIdentifier());
        self::assertSame((string) $systemId, (string) $policies[(string) $systemId]->policyIdentifier());
        self::assertSame((string) $account, (string) $repository->findByIds([$id])[(string) $id]->accountIdentifier());
        self::assertFalse($repository->findByIds([$id])[(string) $id]->isSystemPolicy());
        self::assertTrue($repository->findByIds([$systemId])[(string) $systemId]->isSystemPolicy());
    }

    public function testConditionRoundTripAndRemoval(): void
    {
        $id = new PolicyIdentifier(StrTestHelper::generateUuid());
        $clauses = [
            ['key' => 'resource:accountId', 'operator' => 'eq', 'value' => 'account-a'],
            ['key' => 'resource:accountId', 'operator' => 'ne', 'value' => 'account-b'],
            ['key' => 'resource:accountId', 'operator' => 'in', 'value' => ['account-a', 'account-c']],
            ['key' => 'resource:accountId', 'operator' => 'not_in', 'value' => []],
        ];
        $condition = new Condition(array_map(static fn (array $clause): ConditionClause => new ConditionClause(
            ConditionKey::from($clause['key']),
            ConditionOperator::from($clause['operator']),
            $clause['value'],
        ), $clauses));
        $statements = [
            new Statement(Effect::ALLOW, [Action::PRINCIPAL_GROUP_READ], [ResourceType::PRINCIPAL_GROUP], $condition),
            new Statement(Effect::DENY, [Action::PRINCIPAL_GROUP_MANAGE], [ResourceType::PRINCIPAL_GROUP], new Condition([])),
            new Statement(Effect::ALLOW, [Action::PRINCIPAL_GROUP_READ], [ResourceType::PRINCIPAL_GROUP]),
        ];
        $repository = new PolicyRepository();
        $repository->save(new Policy($id, 'conditions', $statements, null));

        $stored = PolicyEloquent::query()->findOrFail((string) $id)->statements;
        self::assertArrayHasKey('condition', $stored[0]);
        self::assertArrayHasKey('condition', $stored[1]);
        self::assertArrayHasKey('condition', $stored[2]);
        self::assertSame($clauses, $stored[0]['condition'] ?? null);
        self::assertSame([], $stored[1]['condition'] ?? null);
        self::assertNull($stored[2]['condition'] ?? null);
        self::assertEquals($statements, $repository->findByIds([$id])[(string) $id]->statements());

        $repository->save(new Policy($id, 'conditions', [$statements[2]], null));
        self::assertNull($repository->findByIds([$id])[(string) $id]->statements()[0]->condition());
    }
}
