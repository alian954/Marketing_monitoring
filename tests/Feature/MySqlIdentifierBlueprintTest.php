<?php

namespace Tests\Feature;

use App\Services\MySqlIdentifierBlueprint;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MySqlIdentifierBlueprintTest extends TestCase
{
    private const LONG_TABLE = 'social_engagement_target_google_analytics_reports';

    /** @return array<string, array{string}> */
    public static function limitedDriverProvider(): array
    {
        return ['MySQL' => ['mysql'], 'MariaDB' => ['mariadb']];
    }

    #[DataProvider('limitedDriverProvider')]
    public function test_generated_names_fit_the_identifier_limit_and_stay_unique(string $connection): void
    {
        $names = $this->generatedNames($connection, static function (Blueprint $table): void {
            $table->foreign('google_analytics_connection_id')->references('id')->on('google_analytics_connections');
            $table->foreign('social_engagement_target_id')->references('id')->on('social_engagement_targets');
            $table->index('new_vs_returning_report_expires_at');
            $table->index('new_vs_returning_report_expires_on');
        });

        $this->assertCount(4, array_unique($names));

        foreach ($names as $name) {
            $this->assertLessThanOrEqual(MySqlIdentifierBlueprint::MAX_IDENTIFIER_LENGTH, strlen($name));
        }
    }

    public function test_dropping_by_column_uses_the_name_it_was_created_with(): void
    {
        $created = $this->generatedNames('mysql', static fn (Blueprint $table) => $table->index(['landing_page_expires_at']));
        $dropped = $this->generatedNames('mysql', static fn (Blueprint $table) => $table->dropIndex(['landing_page_expires_at']));

        $this->assertSame($created, $dropped);
    }

    public function test_short_names_and_other_databases_keep_the_framework_names(): void
    {
        $this->assertSame(
            [self::LONG_TABLE.'_tag_index'],
            $this->generatedNames('mysql', static fn (Blueprint $table) => $table->index('tag')),
        );
        $this->assertSame(
            [self::LONG_TABLE.'_landing_page_expires_at_index'],
            $this->generatedNames('sqlite', static fn (Blueprint $table) => $table->index('landing_page_expires_at')),
        );
    }

    /** @return list<string> */
    private function generatedNames(string $connection, Closure $callback): array
    {
        $queries = DB::connection($connection)->pretend(
            static fn () => Schema::connection($connection)->table(self::LONG_TABLE, $callback),
        );
        preg_match_all('/(?:constraint|index) [`"]([^`"]+)[`"]/', implode("\n", array_column($queries, 'query')), $matches);

        return $matches[1];
    }
}
