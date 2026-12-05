<?php

/*
| The implementation tracker's items: the checklist in docs/architecture/16, Section 2 (decision 75).
| Change the two together. Labels are under console.implementation.items in the web app's locales.
|
| code    the item's number in document 16
| owner   who does it: school, vidyamesh, both, or null (nobody: measured, not done)
| blocks  whether the school can go live without it: yes, no, recommended, null (after go-live),
|         or the one area it holds up (online_payments, sms, whatsapp, paid_channels, fees,
|         academics, attendance, exams, full_accounts)
*/

return [
    // A. Sign-up and agreement
    'signup_form' => ['code' => 'A1', 'owner' => 'school', 'blocks' => 'yes'],
    'verification_documents' => ['code' => 'A2', 'owner' => 'school', 'blocks' => 'yes'],
    'approval' => ['code' => 'A3', 'owner' => 'vidyamesh', 'blocks' => 'yes'],
    'terms_accepted' => ['code' => 'A4', 'owner' => 'school', 'blocks' => 'yes'],
    'contacts_named' => ['code' => 'A5', 'owner' => 'school', 'blocks' => 'yes'],
    // B. Approvals to start on day one
    'gateway_application' => ['code' => 'B1', 'owner' => 'school', 'blocks' => 'online_payments'],
    'gateway_tested' => ['code' => 'B2', 'owner' => 'both', 'blocks' => 'online_payments'],
    'dlt_entity' => ['code' => 'B3', 'owner' => 'school', 'blocks' => 'sms'],
    'dlt_templates' => ['code' => 'B4', 'owner' => 'both', 'blocks' => 'sms'],
    'whatsapp_verification' => ['code' => 'B5', 'owner' => 'school', 'blocks' => 'whatsapp'],
    'whatsapp_templates' => ['code' => 'B6', 'owner' => 'vidyamesh', 'blocks' => 'whatsapp'],
    'messaging_credit' => ['code' => 'B7', 'owner' => 'both', 'blocks' => 'paid_channels'],
    // C. School setup
    'profile_branding' => ['code' => 'C1', 'owner' => 'school', 'blocks' => 'yes'],
    'entities_banks' => ['code' => 'C2', 'owner' => 'school', 'blocks' => 'fees'],
    'academic_year' => ['code' => 'C3', 'owner' => 'school', 'blocks' => 'yes'],
    'classes_sections' => ['code' => 'C4', 'owner' => 'both', 'blocks' => 'yes'],
    'subjects' => ['code' => 'C5', 'owner' => 'both', 'blocks' => 'academics'],
    'number_series' => ['code' => 'C6', 'owner' => 'both', 'blocks' => 'yes'],
    'roles_thresholds' => ['code' => 'C7', 'owner' => 'school', 'blocks' => 'yes'],
    'custom_fields' => ['code' => 'C8', 'owner' => 'both', 'blocks' => 'no'],
    'attendance_settings' => ['code' => 'C9', 'owner' => 'school', 'blocks' => 'attendance'],
    'custom_domain' => ['code' => 'C10', 'owner' => 'both', 'blocks' => 'no'],
    // D. Data migration
    'data_collected' => ['code' => 'D1', 'owner' => 'school', 'blocks' => 'yes'],
    'data_cleaned' => ['code' => 'D2', 'owner' => 'both', 'blocks' => 'yes'],
    'staff_imported' => ['code' => 'D3', 'owner' => 'both', 'blocks' => 'yes'],
    'students_imported' => ['code' => 'D4', 'owner' => 'both', 'blocks' => 'yes'],
    'strength_signed_off' => ['code' => 'D5', 'owner' => 'school', 'blocks' => 'yes'],
    'photos_uploaded' => ['code' => 'D6', 'owner' => 'school', 'blocks' => 'no'],
    'fee_balances_imported' => ['code' => 'D7', 'owner' => 'both', 'blocks' => 'fees'],
    'account_balances' => ['code' => 'D8', 'owner' => 'school', 'blocks' => 'full_accounts'],
    'guardian_mobiles' => ['code' => 'D9', 'owner' => null, 'blocks' => 'no'],
    // E. Fees
    'fee_heads' => ['code' => 'E1', 'owner' => 'both', 'blocks' => 'fees'],
    'fee_structures' => ['code' => 'E2', 'owner' => 'both', 'blocks' => 'fees'],
    'concessions' => ['code' => 'E3', 'owner' => 'school', 'blocks' => 'fees'],
    'late_fee_rules' => ['code' => 'E4', 'owner' => 'school', 'blocks' => 'no'],
    'demands_checked' => ['code' => 'E5', 'owner' => 'both', 'blocks' => 'fees'],
    'receipt_template' => ['code' => 'E6', 'owner' => 'school', 'blocks' => 'fees'],
    'cashiers_trained' => ['code' => 'E7', 'owner' => 'both', 'blocks' => 'fees'],
    // F. Documents and templates
    'tc_template' => ['code' => 'F1', 'owner' => 'both', 'blocks' => 'no'],
    'id_card_template' => ['code' => 'F2', 'owner' => 'both', 'blocks' => 'no'],
    'certificates' => ['code' => 'F3', 'owner' => 'both', 'blocks' => 'no'],
    'report_card_template' => ['code' => 'F4', 'owner' => 'both', 'blocks' => 'exams'],
    // G. People and training
    'staff_invited' => ['code' => 'G1', 'owner' => 'school', 'blocks' => 'yes'],
    'teacher_allocations' => ['code' => 'G2', 'owner' => 'school', 'blocks' => 'attendance'],
    'training' => ['code' => 'G3', 'owner' => 'vidyamesh', 'blocks' => 'yes'],
    'parent_announcement' => ['code' => 'G4', 'owner' => 'both', 'blocks' => 'yes'],
    'parent_notice' => ['code' => 'G5', 'owner' => 'school', 'blocks' => 'yes'],
    // H. Go-live
    'parallel_run' => ['code' => 'H1', 'owner' => 'school', 'blocks' => 'recommended'],
    'go_live_checks' => ['code' => 'H2', 'owner' => 'vidyamesh', 'blocks' => 'yes'],
    'parents_invited' => ['code' => 'H3', 'owner' => 'school', 'blocks' => null],
    'first_week_support' => ['code' => 'H4', 'owner' => 'vidyamesh', 'blocks' => null],
    'review_30_days' => ['code' => 'H5', 'owner' => 'both', 'blocks' => null],
];
