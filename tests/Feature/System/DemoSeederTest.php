<?php

use Database\Seeders\Demo\DemoIdentitySeeder;

it('loads demo people who can sign in at their own schools, and can be run twice', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoIdentitySeeder::class);

    $this->browser('sri-vidya-chennai.vidyamesh.localhost')
        ->post('/api/v1/auth/login', ['login' => '9876543210', 'password' => DemoIdentitySeeder::PASSWORD])
        ->assertOk()
        ->assertJsonCount(2, 'data.memberships')
        ->assertJsonPath('data.permissions', ['access.impersonation.view', 'access.role.manage', 'access.role.view', 'approvals.workflow.edit', 'approvals.workflow.view', 'audit.log.view', 'custom_fields.field.manage', 'custom_fields.field.view', 'documents.template.edit', 'documents.template.view', 'messaging.log.view', 'messaging.template.edit', 'messaging.template.view', 'messaging.wallet.view', 'school.profile.edit', 'school.profile.view', 'sequences.series.edit', 'sequences.series.view']);

    $this->browser('sri-vidya-chennai.vidyamesh.localhost')
        ->post('/api/v1/auth/login', ['login' => 'arun@bharathi.example', 'password' => DemoIdentitySeeder::PASSWORD])
        ->assertStatus(422);
});

it('refuses to load demo data in production', function () {
    app()->detectEnvironment(fn () => 'production');

    // Called directly: db:seed itself also stops at a confirmation prompt in production.
    expect(fn () => app(DemoIdentitySeeder::class)->setContainer(app())->__invoke())->toThrow(RuntimeException::class, 'never be loaded in production');
});
