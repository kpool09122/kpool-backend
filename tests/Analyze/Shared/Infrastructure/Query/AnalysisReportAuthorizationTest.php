<?php

declare(strict_types=1);

namespace Tests\Analyze\Shared\Infrastructure\Query;

use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Source\Analyze\App\Application\UseCase\Query\AppDailySummaryReportReadModel;
use Source\Analyze\App\Application\UseCase\Query\GetAppDailySummaryReport\GetAppDailySummaryReportInput;
use Source\Analyze\App\Application\UseCase\Query\GetAppDailySummaryReport\GetAppDailySummaryReportInterface;
use Source\Analyze\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Analyze\Shared\Domain\Exception\UnauthorizedException;
use Source\Analyze\Shared\Domain\ValueObject\ReportingPeriod;
use Source\Analyze\Shared\Domain\ValueObject\UtcDate;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiDailySummaryReport\GetWikiDailySummaryReportInput;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiDailySummaryReport\GetWikiDailySummaryReportInterface;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport\GetWikiTrafficReportInput;
use Source\Analyze\Wiki\Application\UseCase\Query\GetWikiTrafficReport\GetWikiTrafficReportInterface;
use Source\Analyze\Wiki\Application\UseCase\Query\WikiDailySummaryReportReadModel;
use Source\Analyze\Wiki\Application\UseCase\Query\WikiTrafficReportReadModel;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\AnalyzeAppMetrics;
use Tests\Helper\CreateAccount;
use Tests\Helper\CreateAnalyzePrincipal;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class AnalysisReportAuthorizationTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function contexts(): iterable
    {
        yield 'App' => ['app'];
        yield 'Wiki' => ['wiki'];
        yield 'Traffic' => ['traffic'];
    }

    #[DataProvider('contexts')]
    public function testQueryRejectsCallersWithoutAnAnalyzePrincipal(string $context): void
    {
        $this->expectException(UnauthorizedException::class);
        $this->report($context, new PrincipalIdentifier(StrTestHelper::generateUuid()));
    }

    /** @return iterable<string, array{string, string}> */
    public static function revokedAccess(): iterable
    {
        foreach (self::contexts() as $name => [$context]) {
            foreach (['suspended', 'forced_stop', 'missing_grant', 'explicit_deny', 'deleted', 'foreign_group', 'foreign_role', 'foreign_policy'] as $scenario) {
                yield $name . ': ' . $scenario => [$context, $scenario];
            }
        }
    }

    #[DataProvider('revokedAccess')]
    public function testQueryRechecksCurrentPermissionsOnEveryRequest(string $context, string $scenario): void
    {
        $principal = CreateAnalyzePrincipal::create();
        $identifier = $principal->principalIdentifier();
        $before = $this->report($context, $identifier)->toArray();
        self::assertSame($before, $this->report($context, $identifier)->toArray());
        switch ($scenario) {
            case 'suspended':
            case 'forced_stop':
                DB::table('analyze_principals')->where('id', (string) $identifier)->update(['status' => $scenario]);

                break;
            case 'deleted':
                DB::table('analyze_principals')->where('id', (string) $identifier)->delete();

                break;
            case 'missing_grant':
                DB::table('analyze_principal_group_memberships')->where('principal_id', (string) $identifier)->delete();

                break;
            case 'explicit_deny':
                $deny = StrTestHelper::generateUuid();
                DB::table('analyze_policies')->insert(['id' => $deny, 'name' => 'Deny', 'statements' => json_encode([['effect' => 'deny', 'actions' => ['analysis:view'], 'resource_types' => ['analysis']]], JSON_THROW_ON_ERROR)]);
                DB::table('analyze_role_policy_attachments')->insert(['role_id' => '08370000-0000-7000-8000-000000000002', 'policy_id' => $deny]);

                break;
            default:
                $otherAccount = StrTestHelper::generateUuid();
                CreateAccount::create($otherAccount);
                $table = match ($scenario) {
                    'foreign_group' => 'analyze_principal_groups',
                    'foreign_role' => 'analyze_roles',
                    'foreign_policy' => 'analyze_policies',
                    default => throw new LogicException('Unknown access scenario.'),
                };
                $query = DB::table($table);
                if ($scenario === 'foreign_group') {
                    $query->where('account_id', (string) $principal->accountIdentifier());
                }
                $query->update(['account_id' => $otherAccount]);
        }
        $this->expectException(UnauthorizedException::class);
        $this->report($context, $identifier);
    }

    #[DataProvider('contexts')]
    public function testAnUnenrolledPrincipalCannotReadAnotherCallersReport(string $context): void
    {
        $principal = CreateAnalyzePrincipal::create();
        $this->report($context, $principal->principalIdentifier());
        $this->expectException(UnauthorizedException::class);
        $this->report($context, new PrincipalIdentifier(StrTestHelper::generateUuid()));
    }

    #[DataProvider('contexts')]
    public function testAuthorizedPrincipalsCanReadTheSameReport(string $context): void
    {
        $first = CreateAnalyzePrincipal::create();
        $second = CreateAnalyzePrincipal::create();
        $expected = $this->report($context, $first->principalIdentifier())->toArray();
        self::assertSame($expected, $this->report($context, $second->principalIdentifier())->toArray());
    }

    private function report(string $context, PrincipalIdentifier $principalIdentifier): AppDailySummaryReportReadModel|WikiDailySummaryReportReadModel|WikiTrafficReportReadModel
    {
        $day = new UtcDate('2020-01-01');
        $period = new ReportingPeriod($day, $day, AnalyzeAppMetrics::now());
        if ($context === 'traffic') {
            return $this->app()->make(GetWikiTrafficReportInterface::class)->process(new GetWikiTrafficReportInput($principalIdentifier, $period, new WikiIdentifier('69200000-0000-7000-8000-000000000001')));
        }
        if ($context === 'wiki') {
            return $this->app()->make(GetWikiDailySummaryReportInterface::class)->process(new GetWikiDailySummaryReportInput($principalIdentifier, $period));
        }

        return $this->app()->make(GetAppDailySummaryReportInterface::class)->process(new GetAppDailySummaryReportInput($principalIdentifier, $period));
    }
}
