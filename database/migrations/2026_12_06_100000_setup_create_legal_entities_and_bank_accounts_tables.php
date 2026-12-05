<?php

use App\Platform\Tenancy\Database\TenantSchema;
use App\Platform\Tenancy\Enums\TableKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Legal entities and their bank accounts (decision 79): the trusts, societies and
| companies a campus collects money for. Organization tables, shared by its schools.
| Never deleted: marked inactive instead.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('legal_entities', function (Blueprint $table) {
            $table->string('name', 150);
            $table->string('kind', 20);
            // Encrypted (Laravel encrypted cast): text, not a fixed length.
            $table->text('pan')->nullable();
            $table->string('tan', 10)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('registration_no', 100)->nullable();
            $table->text('address')->nullable();
            // Null until chosen with the auditor; no entry can be posted before (decision 5).
            $table->string('accounting_basis', 10)->nullable();
            $table->date('books_start_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        }, TableKind::Organization);

        DB::statement("ALTER TABLE legal_entities ADD CONSTRAINT legal_entities_kind_check CHECK (kind IN ('trust', 'society', 'company', 'other'))");
        DB::statement("ALTER TABLE legal_entities ADD CONSTRAINT legal_entities_basis_check CHECK (accounting_basis IN ('accrual', 'cash'))");
        DB::statement('CREATE UNIQUE INDEX legal_entities_name_unique ON legal_entities (organization_id, lower(name))');
        DB::statement('CREATE UNIQUE INDEX legal_entities_gstin_unique ON legal_entities (organization_id, gstin) WHERE gstin IS NOT NULL');

        TenantSchema::tenantTable('bank_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('legal_entity_id');
            // The account always belongs to an entity of the same organization.
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            $table->index(['organization_id', 'legal_entity_id']);
            $table->string('bank_name', 100);
            $table->string('branch', 100)->nullable();
            $table->text('account_no');
            $table->char('account_no_last4', 4);
            // HMAC of the account number with the app key: finds a duplicate without decrypting.
            $table->char('account_no_hash', 64);
            $table->char('ifsc', 11);
            $table->string('account_type', 10);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['organization_id', 'account_no_hash']);
        }, TableKind::Organization);

        DB::statement("ALTER TABLE bank_accounts ADD CONSTRAINT bank_accounts_type_check CHECK (account_type IN ('current', 'savings'))");
        DB::statement("ALTER TABLE bank_accounts ADD CONSTRAINT bank_accounts_ifsc_check CHECK (ifsc ~ '^[A-Z]{4}0[A-Z0-9]{6}$')");

        // Financial records are marked inactive, never deleted.
        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON legal_entities, bank_accounts FROM {$app}");

        // Promised by the number series table: receipt series are kept per legal entity.
        DB::statement('ALTER TABLE number_sequences ADD CONSTRAINT number_sequences_legal_entity_fk '
            .'FOREIGN KEY (organization_id, legal_entity_id) REFERENCES legal_entities (organization_id, id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE number_sequences DROP CONSTRAINT IF EXISTS number_sequences_legal_entity_fk');
        DB::statement('DROP TABLE IF EXISTS bank_accounts');
        DB::statement('DROP TABLE IF EXISTS legal_entities');
    }
};
