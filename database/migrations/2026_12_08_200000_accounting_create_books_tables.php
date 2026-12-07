<?php

use App\Platform\Tenancy\Database\TenantSchema;
use App\Platform\Tenancy\Enums\TableKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The books of account of each legal entity (decision 110, Phase 4a M1 part A; documents 04,
| Section 9, and 10): fiscal years and their monthly periods, the chart of accounts, which
| account each posting rule uses, and the journal. Organization tables, as the entities are;
| a journal entry carries the campus it was made for (its cost centre), so a school sees its
| own entries and the organization sees all.
|
| The database itself keeps the journal honest, whatever the code does:
| - an entry balances (debits equal credits, at least two lines) when its transaction commits;
| - lines are added only in the transaction that made their entry, to accounts of its entity;
| - nothing posted is ever changed or deleted;
| - an entry goes only into an open period of an open year, of an entity whose accounting
|   basis is chosen; it takes the next number of its year;
| - the basis and the books' start cannot change once the books have entries.
*/
return new class extends Migration
{
    public function up(): void
    {
        $app = config('tenancy.roles.app');
        $entity = function (Blueprint $table): void {
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            $table->index(['organization_id', 'legal_entity_id']);
        };

        TenantSchema::tenantTable('fiscal_years', function (Blueprint $table) use ($entity) {
            $entity($table);
            $table->string('name', 20);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('open');
            // The next journal entry number of the year, taken by the database when an entry is posted.
            $table->unsignedInteger('next_entry_no')->default(1);
            $table->timestampsTz();
            $table->unique(['legal_entity_id', 'starts_on']);
            $table->unique(['legal_entity_id', 'name']);
        }, TableKind::Organization);
        DB::statement("ALTER TABLE fiscal_years ADD CONSTRAINT fiscal_years_status_check CHECK (status IN ('open', 'closing', 'closed'))");
        DB::statement('ALTER TABLE fiscal_years ADD CONSTRAINT fiscal_years_dates_check CHECK (ends_on > starts_on AND ends_on < starts_on + 400)');

        TenantSchema::tenantTable('fiscal_periods', function (Blueprint $table) use ($entity) {
            $entity($table);
            $table->unsignedBigInteger('fiscal_year_id');
            $table->foreign(['organization_id', 'fiscal_year_id'])->references(['organization_id', 'id'])->on('fiscal_years');
            $table->string('name', 20);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('open');
            $table->unsignedBigInteger('locked_by')->nullable();
            $table->timestampTz('locked_at')->nullable();
            $table->timestampsTz();
            $table->unique(['fiscal_year_id', 'starts_on']);
        }, TableKind::Organization);
        DB::statement("ALTER TABLE fiscal_periods ADD CONSTRAINT fiscal_periods_status_check CHECK (status IN ('open', 'locked'))");
        DB::statement('ALTER TABLE fiscal_periods ADD CONSTRAINT fiscal_periods_dates_check CHECK (ends_on >= starts_on)');

        TenantSchema::tenantTable('accounts', function (Blueprint $table) use ($entity) {
            $entity($table);
            $table->string('code', 10);
            $table->string('name', 120);
            $table->string('kind', 10);
            // Shown as a deduction from its kind, such as fee concessions against income.
            $table->boolean('is_contra')->default(false);
            $table->boolean('is_group')->default(false);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->foreign(['organization_id', 'parent_id'])->references(['organization_id', 'id'])->on('accounts');
            // The bank account an account of the bank group stands for.
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->foreign(['organization_id', 'bank_account_id'])->references(['organization_id', 'id'])->on('bank_accounts');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->unique(['legal_entity_id', 'code']);
        }, TableKind::Organization);
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_kind_check CHECK (kind IN ('asset', 'liability', 'fund', 'income', 'expense'))");
        DB::statement('CREATE UNIQUE INDEX accounts_bank_unique ON accounts (legal_entity_id, bank_account_id) WHERE bank_account_id IS NOT NULL');

        TenantSchema::tenantTable('account_mappings', function (Blueprint $table) use ($entity) {
            $entity($table);
            $table->string('system_key', 60);
            $table->unsignedBigInteger('account_id');
            $table->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts');
            $table->timestampsTz();
            $table->unique(['legal_entity_id', 'system_key']);
        }, TableKind::Organization);

        TenantSchema::tenantTable('journal_entries', function (Blueprint $table) use ($entity) {
            $entity($table);
            $table->unsignedBigInteger('fiscal_year_id');
            $table->foreign(['organization_id', 'fiscal_year_id'])->references(['organization_id', 'id'])->on('fiscal_years');
            $table->unsignedBigInteger('fiscal_period_id');
            $table->foreign(['organization_id', 'fiscal_period_id'])->references(['organization_id', 'id'])->on('fiscal_periods');
            // Set by the database from the year's counter.
            $table->unsignedInteger('entry_no')->default(0);
            $table->date('entry_date');
            $table->string('voucher_type', 10);
            $table->string('event_key', 60);
            $table->string('source_type', 60);
            $table->unsignedBigInteger('source_id');
            $table->string('narration', 300);
            $table->unsignedBigInteger('reverses_entry_id')->nullable();
            $table->foreign(['organization_id', 'reverses_entry_id'])->references(['organization_id', 'id'])->on('journal_entries');
            $table->unsignedBigInteger('posted_by');
            $table->timestampTz('posted_at');
            $table->timestampTz('created_at')->nullable();
            // One event posts once.
            $table->unique(['legal_entity_id', 'source_type', 'source_id', 'event_key']);
            $table->unique(['fiscal_year_id', 'entry_no']);
            $table->index(['legal_entity_id', 'entry_date']);
        }, TableKind::OrganizationOrSchool);
        // The transaction that posted the entry: only it may add the entry's lines.
        DB::statement('ALTER TABLE journal_entries ADD COLUMN posted_txid xid8 NOT NULL DEFAULT pg_current_xact_id()');
        DB::statement("ALTER TABLE journal_entries ADD CONSTRAINT journal_entries_voucher_check CHECK (voucher_type IN ('receipt', 'payment', 'journal', 'contra', 'system'))");
        DB::statement('CREATE UNIQUE INDEX journal_entries_reversed_once ON journal_entries (reverses_entry_id) WHERE reverses_entry_id IS NOT NULL');

        TenantSchema::tenantTable('journal_lines', function (Blueprint $table) {
            $table->unsignedBigInteger('journal_entry_id');
            $table->foreign(['organization_id', 'journal_entry_id'])->references(['organization_id', 'id'])->on('journal_entries');
            $table->unsignedBigInteger('account_id');
            $table->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts');
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            // Whose balance the line is: a student on a receivable line, later staff or a vendor.
            $table->string('party_type', 60)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('narration', 300)->nullable();
            $table->index('journal_entry_id');
            $table->index(['account_id', 'journal_entry_id']);
            $table->index(['party_type', 'party_id']);
        }, TableKind::OrganizationOrSchool);
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_amount_check CHECK (debit >= 0 AND credit >= 0 AND (debit = 0) <> (credit = 0))');
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_party_check CHECK ((party_type IS NULL) = (party_id IS NULL))');

        DB::unprepared(<<<'SQL'
            -- A year does not overlap another of its entity.
            CREATE OR REPLACE FUNCTION fiscal_years_no_overlap() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM fiscal_years y WHERE y.legal_entity_id = NEW.legal_entity_id AND y.id <> NEW.id
                           AND daterange(y.starts_on, y.ends_on, '[]') && daterange(NEW.starts_on, NEW.ends_on, '[]')) THEN
                    RAISE EXCEPTION 'fiscal_year_overlaps' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER fiscal_years_no_overlap BEFORE INSERT OR UPDATE OF starts_on, ends_on ON fiscal_years
                FOR EACH ROW EXECUTE FUNCTION fiscal_years_no_overlap();

            -- A year's dates are fixed once it has periods, and its entry numbers only go forward.
            CREATE OR REPLACE FUNCTION fiscal_years_fixed() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.next_entry_no < OLD.next_entry_no OR NEW.legal_entity_id <> OLD.legal_entity_id
                    OR ((NEW.starts_on <> OLD.starts_on OR NEW.ends_on <> OLD.ends_on) AND EXISTS (SELECT 1 FROM fiscal_periods WHERE fiscal_year_id = NEW.id)) THEN
                    RAISE EXCEPTION 'fiscal_year_fixed' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER fiscal_years_fixed BEFORE UPDATE ON fiscal_years
                FOR EACH ROW EXECUTE FUNCTION fiscal_years_fixed();

            -- A period lies inside its year, and once locked stays locked.
            CREATE OR REPLACE FUNCTION fiscal_periods_check() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE y fiscal_years;
            BEGIN
                SELECT * INTO y FROM fiscal_years WHERE id = NEW.fiscal_year_id;
                IF y.legal_entity_id <> NEW.legal_entity_id OR NEW.starts_on < y.starts_on OR NEW.ends_on > y.ends_on THEN
                    RAISE EXCEPTION 'fiscal_period_outside_year' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.status = 'locked' AND NEW.status <> 'locked' THEN
                    RAISE EXCEPTION 'fiscal_period_locked' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND (NEW.starts_on <> OLD.starts_on OR NEW.ends_on <> OLD.ends_on OR NEW.fiscal_year_id <> OLD.fiscal_year_id) THEN
                    RAISE EXCEPTION 'fiscal_period_fixed' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER fiscal_periods_check BEFORE INSERT OR UPDATE ON fiscal_periods
                FOR EACH ROW EXECUTE FUNCTION fiscal_periods_check();

            -- An entry: into an open period of an open year of its entity, dated inside it, for an
            -- entity whose basis is chosen; numbered from its year; remembered with its transaction.
            CREATE OR REPLACE FUNCTION journal_entries_before_insert() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE p fiscal_periods; y fiscal_years; basis text; reversed journal_entries;
            BEGIN
                SELECT * INTO p FROM fiscal_periods WHERE id = NEW.fiscal_period_id;
                SELECT * INTO y FROM fiscal_years WHERE id = NEW.fiscal_year_id FOR UPDATE;
                IF p.fiscal_year_id <> y.id OR y.legal_entity_id <> NEW.legal_entity_id THEN
                    RAISE EXCEPTION 'journal_period_mismatch' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.entry_date < p.starts_on OR NEW.entry_date > p.ends_on THEN
                    RAISE EXCEPTION 'journal_date_outside_period' USING ERRCODE = 'check_violation';
                END IF;
                IF p.status <> 'open' OR y.status <> 'open' THEN
                    RAISE EXCEPTION 'journal_period_locked' USING ERRCODE = 'check_violation';
                END IF;
                SELECT accounting_basis INTO basis FROM legal_entities WHERE id = NEW.legal_entity_id;
                IF basis IS NULL THEN
                    RAISE EXCEPTION 'journal_basis_not_chosen' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.reverses_entry_id IS NOT NULL THEN
                    SELECT * INTO reversed FROM journal_entries WHERE id = NEW.reverses_entry_id;
                    IF reversed.legal_entity_id <> NEW.legal_entity_id THEN
                        RAISE EXCEPTION 'journal_reversal_mismatch' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                NEW.entry_no := y.next_entry_no;
                UPDATE fiscal_years SET next_entry_no = next_entry_no + 1 WHERE id = y.id;
                NEW.posted_txid := pg_current_xact_id();
                RETURN NEW;
            END $$;
            CREATE TRIGGER journal_entries_before_insert BEFORE INSERT ON journal_entries
                FOR EACH ROW EXECUTE FUNCTION journal_entries_before_insert();

            -- When the transaction commits, each entry it posted balances.
            CREATE OR REPLACE FUNCTION journal_entries_balanced() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE lines integer; debits numeric; credits numeric;
            BEGIN
                SELECT count(*), coalesce(sum(debit), 0), coalesce(sum(credit), 0) INTO lines, debits, credits
                    FROM journal_lines WHERE journal_entry_id = NEW.id;
                IF lines < 2 OR debits <> credits OR debits = 0 THEN
                    RAISE EXCEPTION 'journal_entry_unbalanced: entry % has % lines, debits %, credits %', NEW.id, lines, debits, credits
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NULL;
            END $$;
            CREATE CONSTRAINT TRIGGER journal_entries_balanced AFTER INSERT ON journal_entries
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION journal_entries_balanced();

            -- A line: added by the transaction that posted its entry, for the same campus, to an
            -- active account of the entry's entity that is not a group.
            CREATE OR REPLACE FUNCTION journal_lines_before_insert() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE e journal_entries; a accounts;
            BEGIN
                SELECT * INTO e FROM journal_entries WHERE id = NEW.journal_entry_id;
                IF e.posted_txid <> pg_current_xact_id() THEN
                    RAISE EXCEPTION 'journal_entry_closed' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.school_id IS DISTINCT FROM e.school_id THEN
                    RAISE EXCEPTION 'journal_line_campus_mismatch' USING ERRCODE = 'check_violation';
                END IF;
                SELECT * INTO a FROM accounts WHERE id = NEW.account_id;
                IF a.legal_entity_id <> e.legal_entity_id OR a.is_group OR NOT a.is_active THEN
                    RAISE EXCEPTION 'journal_line_account_invalid' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER journal_lines_before_insert BEFORE INSERT ON journal_lines
                FOR EACH ROW EXECUTE FUNCTION journal_lines_before_insert();

            -- Posted is posted: corrections are reversing entries.
            CREATE OR REPLACE FUNCTION journal_refuse_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'journal_posted_is_final' USING ERRCODE = 'insufficient_privilege';
            END $$;
            CREATE TRIGGER journal_entries_final BEFORE UPDATE OR DELETE ON journal_entries
                FOR EACH ROW EXECUTE FUNCTION journal_refuse_change();
            CREATE TRIGGER journal_lines_final BEFORE UPDATE OR DELETE ON journal_lines
                FOR EACH ROW EXECUTE FUNCTION journal_refuse_change();

            -- An account's entity and kind are fixed; a group stays a group while it has accounts, and an
            -- account with lines stays an account.
            CREATE OR REPLACE FUNCTION accounts_check() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE parent accounts;
            BEGIN
                IF NEW.parent_id IS NOT NULL THEN
                    SELECT * INTO parent FROM accounts WHERE id = NEW.parent_id;
                    IF parent.legal_entity_id <> NEW.legal_entity_id OR NOT parent.is_group OR parent.kind <> NEW.kind THEN
                        RAISE EXCEPTION 'account_parent_invalid' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.legal_entity_id <> OLD.legal_entity_id OR NEW.kind <> OLD.kind THEN
                        RAISE EXCEPTION 'account_kind_fixed' USING ERRCODE = 'check_violation';
                    END IF;
                    IF (NEW.is_group <> OLD.is_group AND EXISTS (SELECT 1 FROM journal_lines WHERE account_id = NEW.id))
                        OR (NOT NEW.is_group AND OLD.is_group AND EXISTS (SELECT 1 FROM accounts WHERE parent_id = NEW.id)) THEN
                        RAISE EXCEPTION 'account_group_fixed' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER accounts_check BEFORE INSERT OR UPDATE ON accounts
                FOR EACH ROW EXECUTE FUNCTION accounts_check();

            -- A mapping points at an account of its own entity: a group for a key ending in _group (where
            -- new accounts go, such as each bank account), otherwise an account entries are posted to.
            CREATE OR REPLACE FUNCTION account_mappings_check() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE a accounts;
            BEGIN
                SELECT * INTO a FROM accounts WHERE id = NEW.account_id;
                IF a.legal_entity_id <> NEW.legal_entity_id OR a.is_group <> (NEW.system_key LIKE '%\_group') THEN
                    RAISE EXCEPTION 'account_mapping_invalid' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER account_mappings_check BEFORE INSERT OR UPDATE ON account_mappings
                FOR EACH ROW EXECUTE FUNCTION account_mappings_check();

            -- The basis and the books' start are settled once the books have entries (decision 5):
            -- the basis while a year with entries is not closed, the start for good.
            CREATE OR REPLACE FUNCTION legal_entities_books_settled() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.accounting_basis IS DISTINCT FROM OLD.accounting_basis AND EXISTS (
                    SELECT 1 FROM fiscal_years WHERE legal_entity_id = NEW.id AND next_entry_no > 1 AND status <> 'closed') THEN
                    RAISE EXCEPTION 'books_in_use: accounting_basis' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.books_start_on IS DISTINCT FROM OLD.books_start_on AND EXISTS (
                    SELECT 1 FROM fiscal_years WHERE legal_entity_id = NEW.id AND next_entry_no > 1) THEN
                    RAISE EXCEPTION 'books_in_use: books_start_on' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER legal_entities_books_settled BEFORE UPDATE OF accounting_basis, books_start_on ON legal_entities
                FOR EACH ROW EXECUTE FUNCTION legal_entities_books_settled();
        SQL);

        // Books are never deleted; the journal is only added to.
        DB::statement("REVOKE DELETE, TRUNCATE ON fiscal_years, fiscal_periods, accounts FROM {$app}");
        TenantSchema::appendOnly('journal_entries');
        TenantSchema::appendOnly('journal_lines');
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS legal_entities_books_settled ON legal_entities;
            DROP TABLE IF EXISTS journal_lines;
            DROP TABLE IF EXISTS journal_entries;
            DROP TABLE IF EXISTS account_mappings;
            DROP TABLE IF EXISTS accounts;
            DROP TABLE IF EXISTS fiscal_periods;
            DROP TABLE IF EXISTS fiscal_years;
            DROP FUNCTION IF EXISTS fiscal_years_fixed, legal_entities_books_settled, account_mappings_check, accounts_check, journal_refuse_change,
                journal_lines_before_insert, journal_entries_balanced, journal_entries_before_insert, fiscal_periods_check, fiscal_years_no_overlap;
        SQL);
    }
};
