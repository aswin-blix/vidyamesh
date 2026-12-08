<?php

/*
| Default roles (docs/architecture/08). Each new school receives a copy of the
| school templates, each organization of the organization templates; the
| platform has one copy of the platform templates. Schools can then edit them
| and add their own.
|
| A template grants only permissions that are registered. Each module adds its
| cells from the matrix when it is built (decision 45).
|
| assign_to: the role is given automatically with every membership of that type.
*/

return [
    // Platform (used only on the admin host, with two-step sign-in)
    'super_admin' => ['level' => 'platform', 'name' => 'Super Admin', 'description' => 'Runs the Vidyamesh platform.', 'permissions' => ['access.role.view', 'access.role.manage', 'audit.log.view', 'platform.organization.view', 'platform.organization.manage', 'platform.plan.view', 'platform.plan.manage', 'platform.subscription.view', 'platform.subscription.manage', 'platform.signup.view', 'platform.signup.approve', 'platform.implementation.view', 'platform.implementation.manage', 'platform.impersonation.start']],
    'platform_support' => ['level' => 'platform', 'name' => 'Platform Support', 'description' => 'Helps schools; reads platform records.', 'permissions' => ['access.role.view', 'platform.organization.view', 'platform.plan.view', 'platform.subscription.view', 'platform.signup.view', 'platform.implementation.view', 'platform.implementation.manage', 'platform.impersonation.start']],
    'platform_finance' => ['level' => 'platform', 'name' => 'Platform Finance', 'description' => 'Subscriptions, invoices and credit wallets.', 'permissions' => ['platform.organization.view', 'platform.plan.view', 'platform.subscription.view', 'platform.subscription.manage', 'platform.implementation.view']],
    'channel_partner' => ['level' => 'platform', 'name' => 'Channel Partner', 'description' => 'Sees only the schools it brought in.', 'permissions' => []],

    // Organization (applies inside every school of the organization)
    'chairman' => ['level' => 'organization', 'name' => 'Chairman / Trustee', 'description' => 'Reads every school of the organization; changes nothing.', 'permissions' => ['access.role.view', 'audit.log.view', 'billing.subscription.view', 'school.legal_entity.view', 'accounting.books.view']],
    'group_admin' => ['level' => 'organization', 'name' => 'Group Admin', 'description' => 'Runs the organization: schools, shared settings, users and roles.', 'permissions' => ['access.role.view', 'access.role.manage', 'audit.log.view', 'billing.subscription.view', 'school.legal_entity.view', 'school.legal_entity.manage', 'school.bank_account.manage', 'accounting.books.view']],

    // School leadership
    'principal' => ['level' => 'school', 'name' => 'Principal', 'description' => 'Leads the school; final approver for most workflows.', 'permissions' => ['school.profile.view', 'school.profile.edit', 'school.academic_year.view', 'school.academic_year.manage', 'school.academic_year.close', 'school.structure.view', 'school.structure.manage', 'school.structure.archive', 'school.calendar.view', 'school.calendar.manage', 'school.calendar.cancel', 'school.module.view', 'school.module.manage', 'access.role.view', 'access.impersonation.view', 'access.role.manage', 'audit.log.view', 'imports.batch.run', 'data.export.personal', 'sequences.series.view', 'sequences.series.edit', 'approvals.workflow.view', 'approvals.workflow.edit', 'custom_fields.field.view', 'custom_fields.field.manage', 'messaging.template.view', 'messaging.template.edit', 'messaging.log.view', 'messaging.wallet.view', 'documents.template.view', 'documents.template.edit', 'students.basic.view', 'students.own.view', 'students.profile.view', 'students.profile.create', 'students.profile.edit', 'students.enrollment.edit', 'students.sensitive_field.view', 'guardians.own.view', 'guardians.profile.view', 'guardians.profile.create', 'guardians.profile.edit', 'students.medical.view', 'students.medical.edit', 'staff.directory.view', 'staff.profile.view', 'staff.profile.create', 'staff.profile.edit', 'staff.profile.relieve', 'staff.department.manage', 'staff.sensitive_field.view', 'staff.bank.view', 'staff.allocation.manage', 'students.leaving.manage', 'students.tc.view', 'students.registers.print', 'students.promotion.manage', 'accounting.books.view', 'fees.setup.view', 'fees.plan.view']],
    'vice_principal' => ['level' => 'school', 'name' => 'Vice Principal', 'description' => 'Supports the principal across the school.', 'permissions' => ['school.profile.view', 'school.academic_year.view', 'school.structure.view', 'school.structure.manage', 'school.calendar.view', 'school.calendar.manage', 'school.calendar.cancel', 'access.role.view', 'sequences.series.view', 'approvals.workflow.view', 'custom_fields.field.view', 'messaging.template.view', 'messaging.log.view', 'messaging.wallet.view', 'documents.template.view', 'students.basic.view', 'students.own.view', 'students.profile.view', 'students.profile.edit', 'students.enrollment.edit', 'guardians.own.view', 'guardians.profile.view', 'guardians.profile.edit', 'staff.directory.view', 'staff.profile.view', 'staff.profile.edit', 'staff.allocation.manage', 'students.tc.view', 'students.registers.print', 'fees.setup.view', 'fees.plan.view']],
    'school_admin' => ['level' => 'school', 'name' => 'School Admin', 'description' => 'Sets up and runs the school office: settings, people, users and roles.', 'permissions' => ['school.profile.view', 'school.profile.edit', 'school.academic_year.view', 'school.academic_year.manage', 'school.structure.view', 'school.structure.manage', 'school.structure.archive', 'school.calendar.view', 'school.calendar.manage', 'school.calendar.cancel', 'school.module.view', 'school.module.manage', 'access.role.view', 'access.impersonation.view', 'access.role.manage', 'audit.log.view', 'imports.batch.run', 'data.export.personal', 'sequences.series.view', 'sequences.series.edit', 'approvals.workflow.view', 'approvals.workflow.edit', 'custom_fields.field.view', 'custom_fields.field.manage', 'messaging.template.view', 'messaging.template.edit', 'messaging.log.view', 'messaging.wallet.view', 'documents.template.view', 'documents.template.edit', 'students.basic.view', 'students.own.view', 'students.profile.view', 'students.profile.create', 'students.profile.edit', 'students.enrollment.edit', 'students.sensitive_field.view', 'students.aadhaar.view_full', 'guardians.own.view', 'guardians.profile.view', 'guardians.profile.create', 'guardians.profile.edit', 'guardians.link.end', 'staff.directory.view', 'staff.profile.view', 'staff.profile.create', 'staff.profile.edit', 'staff.profile.relieve', 'staff.department.manage', 'staff.sensitive_field.view', 'staff.allocation.manage', 'students.leaving.manage', 'students.tc.view', 'students.registers.print', 'students.promotion.manage', 'fees.setup.view', 'fees.plan.view']],
    'academic_coordinator' => ['level' => 'school', 'name' => 'Academic Coordinator', 'description' => 'Academics for the class groups assigned to them.', 'permissions' => ['school.academic_year.view', 'school.structure.view', 'school.calendar.view', 'school.calendar.manage', 'staff.directory.view', 'staff.profile.view']],

    // Academic
    'class_teacher' => ['level' => 'school', 'name' => 'Class Teacher', 'description' => 'Full access to their own section.', 'permissions' => ['school.structure.view', 'school.calendar.view', 'students.own.view', 'guardians.own.view']],
    'subject_teacher' => ['level' => 'school', 'name' => 'Subject Teacher', 'description' => 'The sections and subjects they teach.', 'permissions' => ['school.structure.view', 'school.calendar.view', 'students.own.view']],
    'exam_controller' => ['level' => 'school', 'name' => 'Exam Controller', 'description' => 'Exams, marks, results and report cards.', 'permissions' => ['school.academic_year.view', 'school.structure.view', 'school.calendar.view', 'students.basic.view', 'students.own.view', 'students.profile.view', 'staff.directory.view', 'staff.profile.view']],
    'librarian' => ['level' => 'school', 'name' => 'Librarian', 'description' => 'The library.', 'permissions' => ['students.basic.view', 'staff.directory.view']],
    'counselor' => ['level' => 'school', 'name' => 'Counselor', 'description' => 'Student counselling; the only role that sees counselling notes.', 'permissions' => ['students.basic.view', 'students.own.view', 'students.profile.view', 'guardians.own.view', 'guardians.profile.view']],

    // Finance
    'accountant' => ['level' => 'school', 'name' => 'Accountant', 'description' => 'Fees, approvals and the books.', 'permissions' => ['students.basic.view', 'students.own.view', 'students.profile.view', 'guardians.own.view', 'guardians.profile.view', 'staff.directory.view', 'staff.profile.view', 'staff.bank.view', 'accounting.books.view', 'accounting.books.manage', 'accounting.period.lock', 'fees.setup.view', 'fees.setup.manage', 'fees.plan.view', 'fees.plan.manage']],
    'cashier' => ['level' => 'school', 'name' => 'Cashier', 'description' => 'Collects fees in their own cashier session.', 'permissions' => ['students.basic.view', 'guardians.own.view', 'guardians.profile.view', 'fees.setup.view', 'fees.plan.view']],
    'auditor' => ['level' => 'school', 'name' => 'Auditor', 'description' => 'Reads fees, receipts and accounts, for a limited period.', 'permissions' => ['accounting.books.view', 'fees.setup.view', 'fees.plan.view']],

    // Operations
    'receptionist' => ['level' => 'school', 'name' => 'Receptionist', 'description' => 'Front office: enquiries, visitors and registers.', 'permissions' => ['students.basic.view', 'guardians.own.view', 'guardians.profile.view', 'staff.directory.view']],
    'admission_counselor' => ['level' => 'school', 'name' => 'Admission Counselor', 'description' => 'Enquiries and applications.', 'permissions' => ['students.basic.view', 'fees.setup.view']],
    'transport_manager' => ['level' => 'school', 'name' => 'Transport Manager', 'description' => 'Routes, vehicles and bus users.', 'permissions' => ['staff.directory.view']],
    'bus_conductor' => ['level' => 'school', 'name' => 'Bus Conductor', 'description' => 'Boarding on their own bus.', 'permissions' => []],
    'hostel_warden' => ['level' => 'school', 'name' => 'Hostel Warden', 'description' => 'The hostel and its boarders.', 'permissions' => []],
    'store_manager' => ['level' => 'school', 'name' => 'Store Manager', 'description' => 'Inventory and purchase.', 'permissions' => ['staff.directory.view']],
    'nurse' => ['level' => 'school', 'name' => 'Nurse', 'description' => 'The infirmary and medical records.', 'permissions' => ['students.basic.view', 'students.medical.view', 'students.medical.edit']],
    'gate_security' => ['level' => 'school', 'name' => 'Gate Security', 'description' => 'Visitors, gate passes and pickups.', 'permissions' => ['students.basic.view', 'staff.directory.view']],
    'hr_manager' => ['level' => 'school', 'name' => 'HR Manager', 'description' => 'Staff records, leave and payroll.', 'permissions' => ['staff.directory.view', 'staff.profile.view', 'staff.profile.create', 'staff.profile.edit', 'staff.profile.relieve', 'staff.department.manage', 'staff.sensitive_field.view', 'staff.bank.view']],

    // End users
    'parent' => ['level' => 'school', 'name' => 'Parent / Guardian', 'description' => 'Their linked children, and only what the school has published.', 'permissions' => [], 'assign_to' => 'guardian'],
    'student' => ['level' => 'school', 'name' => 'Student', 'description' => 'Their own records.', 'permissions' => [], 'assign_to' => 'student'],
    'alumni' => ['level' => 'school', 'name' => 'Alumni', 'description' => 'Their own past records and alumni notices.', 'permissions' => []],
];
