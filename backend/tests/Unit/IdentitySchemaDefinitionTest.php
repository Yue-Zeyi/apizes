<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class IdentitySchemaDefinitionTest extends TestCase
{
    public function test_identity_hash_unique_constraint_is_defined_for_baseline_and_upgrades(): void
    {
        $backend = dirname(__DIR__, 2);
        $root = dirname($backend);
        $baseline = file_get_contents($root.'/database.sql');
        $initialMigration = file_get_contents(
            $backend.'/database/migrations/2026_08_28_000006_create_account_security_tables.php'
        );
        $upgradeMigrations = glob(
            $backend.'/database/migrations/*_add_unique_identity_hash.php'
        );

        $this->assertIsString($baseline);
        $this->assertStringContainsString(
            'UNIQUE KEY `uk_identity_verifications_id_hash` (`id_number_hash`)',
            $baseline
        );
        $this->assertIsString($initialMigration);
        $this->assertStringContainsString(
            "->unique('id_number_hash', 'uk_identity_verifications_id_hash')",
            $initialMigration
        );
        $this->assertCount(1, $upgradeMigrations);
        $upgradeMigration = file_get_contents($upgradeMigrations[0]);
        $this->assertIsString($upgradeMigration);
        $this->assertStringContainsString('uk_identity_verifications_id_hash', $upgradeMigration);
    }
}
