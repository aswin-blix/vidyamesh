import { createRouter, createWebHistory } from 'vue-router';
import { useSessionStore } from '@/stores/session';

/** The Students list and a student's page: the whole profile, or the basic view (decision 97). */
const STUDENT_VIEWS = ['students.profile.view', 'students.basic.view', 'students.own.view'];

/** The Staff list and a member's page: the whole record, or the directory (decision 100). */
const STAFF_VIEWS = ['staff.profile.view', 'staff.directory.view'];

/*
| Signed-in pages live inside AppLayout. Their meta drives the shell:
|   title       i18n key for the page title and breadcrumb
|   parent      the route above this one in the breadcrumbs (default: home)
|   nav         { icon, order } to show the page in the menu
|   permission  needed to open it (and to see it in the menu)
|   feature     a config/features.php flag that must be on
*/
const appRoutes = [
    {
        path: '',
        name: 'home',
        component: () => import('@/pages/HomePage.vue'),
        meta: { title: 'nav.home', nav: { icon: 'home', order: 0 } },
    },
    {
        path: 'access',
        name: 'access',
        component: () => import('@/pages/access/AccessPage.vue'),
        meta: { title: 'nav.access', parent: 'home', nav: { icon: 'shield', order: 90 }, permission: 'access.role.view' },
    },
    {
        path: 'approvals',
        name: 'approvals',
        component: () => import('@/pages/approvals/ApprovalsPage.vue'),
        meta: { title: 'nav.approvals', parent: 'home', nav: { icon: 'inbox', order: 20 }, feature: 'approvals' },
    },
    {
        path: 'messages',
        name: 'messages',
        component: () => import('@/pages/messaging/MessagesPage.vue'),
        meta: { title: 'nav.messages', parent: 'home', nav: { icon: 'bell', order: 60 }, permission: 'messaging.log.view' },
    },
    {
        // Students (decision 90): one year's students, a student's page, admitting and changing.
        path: 'students',
        name: 'students',
        component: () => import('@/modules/students/pages/StudentsPage.vue'),
        meta: { title: 'nav.students', parent: 'home', nav: { icon: 'users', order: 10 }, permission: STUDENT_VIEWS },
    },
    {
        // The year's class lists (decision 92): before `students/:id`.
        path: 'students/class-lists',
        name: 'class-lists',
        component: () => import('@/modules/students/pages/ClassListsPage.vue'),
        meta: { title: 'nav.classLists', parent: 'home', nav: { icon: 'checklist', order: 11 }, permission: 'students.profile.view' },
    },
    {
        path: 'students/class-lists/sections/:id',
        name: 'class-list-section',
        component: () => import('@/modules/students/pages/SectionListPage.vue'),
        props: true,
        meta: { title: 'classLists.sectionTitle', parent: 'class-lists', permission: 'students.profile.view' },
    },
    {
        path: 'students/class-lists/batches/:id',
        name: 'class-list-batch',
        component: () => import('@/modules/students/pages/BatchListPage.vue'),
        props: true,
        meta: { title: 'classLists.batchTitle', parent: 'class-lists', permission: 'students.profile.view' },
    },
    {
        // The TC register (decision 107): before `students/:id`.
        path: 'students/transfer-certificates',
        name: 'transfer-certificates',
        component: () => import('@/modules/students/pages/TransferCertificatesPage.vue'),
        meta: { title: 'nav.transferCertificates', parent: 'home', nav: { icon: 'file', order: 12 }, permission: 'students.tc.view' },
    },
    {
        // The Admission and Withdrawal Register and the TC register on paper (decision 109).
        path: 'students/registers',
        name: 'registers',
        component: () => import('@/modules/students/pages/RegistersPage.vue'),
        meta: { title: 'nav.registers', parent: 'home', nav: { icon: 'download', order: 12.1 }, permission: 'students.registers.print' },
    },
    {
        // The year-end rollover and each section's promotion (decision 108).
        path: 'students/promotion',
        name: 'promotion',
        component: () => import('@/modules/students/pages/PromotionPage.vue'),
        meta: { title: 'nav.promotion', parent: 'home', nav: { icon: 'swap', order: 86.05 }, permission: 'students.promotion.manage' },
    },
    {
        path: 'students/promotion/sections/:id',
        name: 'promotion-section',
        component: () => import('@/modules/students/pages/PromotionSectionPage.vue'),
        props: true,
        meta: { title: 'promotion.sectionPageTitle', parent: 'promotion', permission: 'students.promotion.manage' },
    },
    {
        // The books of each legal entity (decision 110).
        path: 'accounting/books',
        name: 'books',
        component: () => import('@/modules/books/pages/BooksPage.vue'),
        meta: { title: 'nav.books', parent: 'home', nav: { icon: 'layers', order: 30 }, permission: 'accounting.books.view' },
    },
    {
        path: 'accounting/books/:entity/accounts',
        name: 'chart-of-accounts',
        component: () => import('@/modules/books/pages/ChartOfAccountsPage.vue'),
        props: true,
        meta: { title: 'accounting.chart.title', parent: 'books', permission: 'accounting.books.view' },
    },
    {
        // Fee groups and fee heads (decision 111).
        path: 'fees/heads',
        name: 'fee-heads',
        component: () => import('@/modules/fees/pages/FeeHeadsPage.vue'),
        meta: { title: 'nav.feeHeads', parent: 'home', nav: { icon: 'receipt', order: 31 }, permission: 'fees.setup.view', feature: 'fees' },
    },
    {
        // Fee structures and installments (decision 112).
        path: 'fees/structures',
        name: 'fee-structures',
        component: () => import('@/modules/fees/pages/FeeStructuresPage.vue'),
        meta: { title: 'nav.feeStructures', parent: 'home', nav: { icon: 'columns', order: 32 }, permission: 'fees.setup.view', feature: 'fees' },
    },
    {
        path: 'fees/structures/:id',
        name: 'fee-structure',
        component: () => import('@/modules/fees/pages/FeeStructurePage.vue'),
        props: true,
        meta: { title: 'fees.structures.one', parent: 'fee-structures', permission: 'fees.setup.view', feature: 'fees' },
    },
    {
        // Each student's fees for the year (decision 113).
        path: 'fees/students',
        name: 'student-fees',
        component: () => import('@/modules/fees/pages/StudentFeesPage.vue'),
        meta: { title: 'nav.studentFees', parent: 'home', nav: { icon: 'users', order: 33 }, permission: 'fees.plan.view', feature: 'fees' },
    },
    {
        path: 'fees/students/:id',
        name: 'student-fee',
        component: () => import('@/modules/fees/pages/StudentFeePage.vue'),
        props: true,
        meta: { title: 'fees.students.one', parent: 'student-fees', permission: 'fees.plan.view', feature: 'fees' },
    },
    {
        // Concessions and their kinds; late fee rules (decision 114).
        path: 'fees/concessions',
        name: 'concessions',
        component: () => import('@/modules/fees/pages/ConcessionsPage.vue'),
        meta: { title: 'nav.concessions', parent: 'home', nav: { icon: 'percent', order: 34 }, permission: 'fees.concession.view', feature: 'fees' },
    },
    {
        path: 'fees/late-fee-rules',
        name: 'late-fee-rules',
        component: () => import('@/modules/fees/pages/LateFeeRulesPage.vue'),
        meta: { title: 'nav.lateFees', parent: 'home', nav: { icon: 'clock', order: 35 }, permission: 'fees.setup.view', feature: 'fees' },
    },
    {
        // The fee counter and its receipts (decision 120).
        path: 'fees/counter',
        name: 'fee-counter',
        component: () => import('@/modules/fees/pages/CounterPage.vue'),
        meta: { title: 'nav.feeCounter', parent: 'home', nav: { icon: 'bank', order: 30 }, permission: 'fees.payment.collect', feature: 'fees' },
    },
    {
        path: 'fees/receipts',
        name: 'fee-receipts',
        component: () => import('@/modules/fees/pages/ReceiptsPage.vue'),
        meta: { title: 'nav.feeReceipts', parent: 'home', nav: { icon: 'file', order: 36 }, permission: ['fees.receipt.view', 'fees.payment.collect'], feature: 'fees' },
    },
    {
        // The cheque register (decision 122).
        path: 'fees/cheques',
        name: 'fee-cheques',
        component: () => import('@/modules/fees/pages/ChequesPage.vue'),
        meta: { title: 'nav.feeCheques', parent: 'home', nav: { icon: 'wallet', order: 37 }, permission: ['fees.cheque.view', 'fees.payment.collect'], feature: 'fees' },
    },
    {
        // Day-end closing and cash deposits (decision 123).
        path: 'fees/closing',
        name: 'fee-closing',
        component: () => import('@/modules/fees/pages/ClosingPage.vue'),
        meta: { title: 'nav.feeClosing', parent: 'home', nav: { icon: 'bank', order: 38 }, permission: ['fees.closing.view', 'fees.payment.collect'], feature: 'fees' },
    },
    {
        // Each legal entity's payment gateway account for online payments (decision 124).
        path: 'fees/online-payments',
        name: 'fee-online-payments',
        component: () => import('@/modules/fees/pages/OnlinePaymentsPage.vue'),
        meta: { title: 'nav.feeOnlinePayments', parent: 'home', nav: { icon: 'swap', order: 39 }, permission: 'fees.gateway.manage', feature: 'fees' },
    },
    {
        // Guardians (decision 94): the school's guardians and each one's family view.
        path: 'guardians',
        name: 'guardians',
        component: () => import('@/modules/guardians/pages/GuardiansPage.vue'),
        meta: { title: 'nav.guardians', parent: 'home', nav: { icon: 'user', order: 12 }, permission: 'guardians.profile.view' },
    },
    {
        path: 'guardians/:id',
        name: 'guardian',
        component: () => import('@/modules/guardians/pages/GuardianPage.vue'),
        props: true,
        meta: { title: 'guardians.familyTitle', parent: 'guardians', permission: 'guardians.profile.view' },
    },
    {
        // Staff (decision 100): the list, adding, a member's page and changing it.
        path: 'staff',
        name: 'staff',
        component: () => import('@/modules/staff/pages/StaffListPage.vue'),
        meta: { title: 'nav.staff', parent: 'home', nav: { icon: 'school', order: 13 }, permission: STAFF_VIEWS },
    },
    {
        path: 'staff/new',
        name: 'staff-add',
        component: () => import('@/modules/staff/pages/StaffFormPage.vue'),
        meta: { title: 'staff.addTitle', parent: 'staff', permission: 'staff.profile.create' },
    },
    {
        path: 'staff/:id',
        name: 'staff-member',
        component: () => import('@/modules/staff/pages/StaffMemberPage.vue'),
        props: true,
        meta: { title: 'staff.memberTitle', parent: 'staff', permission: STAFF_VIEWS },
    },
    {
        path: 'staff/:id/edit',
        name: 'staff-edit',
        component: () => import('@/modules/staff/pages/StaffFormPage.vue'),
        props: true,
        meta: { title: 'staff.edit', parent: 'staff-member', permission: 'staff.profile.edit' },
    },
    {
        // The signed-in person's own staff record (decision 103), from the profile menu.
        path: 'my-record',
        name: 'my-record',
        component: () => import('@/modules/staff/pages/MyStaffRecordPage.vue'),
        meta: { title: 'staff.mine.title', parent: 'home' },
    },
    {
        // Class teachers and subjects (decision 102).
        path: 'staff/teaching',
        name: 'teaching',
        component: () => import('@/modules/staff/pages/TeachingPage.vue'),
        meta: { title: 'nav.teaching', parent: 'home', nav: { icon: 'checklist', order: 13.5 }, permission: 'staff.profile.view' },
    },
    {
        // Settings → Departments and designations (decision 100).
        path: 'settings/departments',
        name: 'staff-lists',
        component: () => import('@/modules/staff/pages/StaffListsPage.vue'),
        meta: { title: 'nav.staffLists', parent: 'home', nav: { icon: 'layers', order: 86.95 }, permission: 'staff.profile.view' },
    },
    {
        path: 'students/new',
        name: 'student-admit',
        component: () => import('@/modules/students/pages/StudentFormPage.vue'),
        meta: { title: 'students.admitTitle', parent: 'students', permission: 'students.profile.create' },
    },
    {
        path: 'students/:id',
        name: 'student',
        component: () => import('@/modules/students/pages/StudentPage.vue'),
        props: true,
        meta: { title: 'students.profileTitle', parent: 'students', permission: STUDENT_VIEWS },
    },
    {
        path: 'students/:id/edit',
        name: 'student-edit',
        component: () => import('@/modules/students/pages/StudentFormPage.vue'),
        props: true,
        meta: { title: 'students.edit', parent: 'student', permission: 'students.profile.edit' },
    },
    {
        // The setup wizard (decision 82): links to the settings pages below.
        path: 'setup',
        name: 'setup',
        component: () => import('@/modules/school-setup/pages/SetupPage.vue'),
        meta: { title: 'nav.setup', parent: 'home', nav: { icon: 'check', order: 85 }, permission: 'school.profile.edit' },
    },
    {
        // The first business module (decision 78).
        path: 'settings/school',
        name: 'school-profile',
        component: () => import('@/modules/school-setup/pages/SchoolProfilePage.vue'),
        meta: { title: 'nav.schoolProfile', parent: 'home', nav: { icon: 'school', order: 89 }, permission: 'school.profile.view' },
    },
    {
        // Shared by every school of the organization (decision 79).
        path: 'settings/legal-entities',
        name: 'legal-entities',
        component: () => import('@/modules/school-setup/pages/LegalEntitiesPage.vue'),
        meta: { title: 'nav.legalEntities', parent: 'home', nav: { icon: 'bank', order: 88 }, permission: 'school.legal_entity.view' },
    },
    {
        path: 'settings/academic-years',
        name: 'academic-years',
        component: () => import('@/modules/school-setup/pages/AcademicYearsPage.vue'),
        meta: { title: 'nav.academicYears', parent: 'home', nav: { icon: 'calendar', order: 86 }, permission: 'school.academic_year.view' },
    },
    {
        // Classes, streams, shifts, houses and rooms (decision 85).
        path: 'settings/structure',
        name: 'structure',
        component: () => import('@/modules/school-setup/pages/StructurePage.vue'),
        meta: { title: 'nav.structure', parent: 'home', nav: { icon: 'columns', order: 86.5 }, permission: 'school.structure.view' },
    },
    {
        // The sections of each academic year (decision 85).
        path: 'settings/sections',
        name: 'sections',
        component: () => import('@/modules/school-setup/pages/SectionsPage.vue'),
        meta: { title: 'nav.sections', parent: 'home', nav: { icon: 'users', order: 86.6 }, permission: 'school.structure.view' },
    },
    {
        // The subjects of each class in a year (decision 85).
        path: 'settings/class-subjects',
        name: 'class-subjects',
        component: () => import('@/modules/school-setup/pages/ClassSubjectsPage.vue'),
        meta: { title: 'nav.classSubjects', parent: 'home', nav: { icon: 'checklist', order: 86.7 }, permission: 'school.structure.view' },
    },
    {
        // The batches of each academic year (decision 85).
        path: 'settings/batches',
        name: 'batches',
        component: () => import('@/modules/school-setup/pages/BatchesPage.vue'),
        meta: { title: 'nav.batches', parent: 'home', nav: { icon: 'layers', order: 86.8 }, permission: 'school.structure.view' },
    },
    {
        // The school calendar of each academic year (decision 89).
        path: 'settings/calendar',
        name: 'calendar',
        component: () => import('@/modules/school-setup/pages/CalendarPage.vue'),
        meta: { title: 'nav.calendar', parent: 'home', nav: { icon: 'calendarDay', order: 86.9 }, permission: 'school.calendar.view' },
    },
    {
        // The school's own choice of modules (decision 80). Off until the first optional module exists.
        path: 'settings/modules',
        name: 'modules',
        component: () => import('@/pages/settings/ModulesPage.vue'),
        meta: { title: 'nav.modules', parent: 'home', nav: { icon: 'grid', order: 87 }, permission: 'school.module.view', feature: 'modules' },
    },
    {
        // Import data (decisions 84, 104): the importers, then one import at whatever step it stands.
        path: 'settings/imports',
        name: 'imports',
        component: () => import('@/pages/imports/ImportsPage.vue'),
        meta: { title: 'nav.imports', parent: 'home', nav: { icon: 'upload', order: 90.8 }, permission: 'imports.batch.run' },
    },
    {
        path: 'settings/imports/:id',
        name: 'import',
        component: () => import('@/pages/imports/ImportBatchPage.vue'),
        props: true,
        meta: { title: 'imports.batchTitle', parent: 'imports', permission: 'imports.batch.run' },
    },
    {
        // How the school's numbers look, such as admission numbers (decision 90).
        path: 'settings/number-series',
        name: 'number-series',
        component: () => import('@/pages/settings/NumberSeriesPage.vue'),
        meta: { title: 'nav.numberSeries', parent: 'home', nav: { icon: 'checklist', order: 90.5 }, permission: 'sequences.series.view' },
    },
    {
        path: 'settings/custom-fields',
        name: 'custom-fields',
        component: () => import('@/pages/settings/CustomFieldsPage.vue'),
        meta: { title: 'nav.customFields', parent: 'home', nav: { icon: 'columns', order: 90 }, permission: 'custom_fields.field.view', feature: 'custom_fields' },
    },
    {
        path: 'settings/document-templates',
        name: 'document-templates',
        component: () => import('@/pages/settings/DocumentTemplatesPage.vue'),
        meta: { title: 'nav.documentTemplates', parent: 'home', nav: { icon: 'file', order: 91 }, permission: 'documents.template.view', feature: 'documents' },
    },
    {
        path: 'settings/document-templates/:key/:language',
        name: 'document-template',
        component: () => import('@/pages/settings/DocumentTemplateEditor.vue'),
        props: (route) => ({ typeKey: route.params.key, language: route.params.language }),
        meta: { title: 'documents.editorTitle', parent: 'document-templates', permission: 'documents.template.view', feature: 'documents' },
    },
    {
        path: 'console/organizations',
        name: 'console-organizations',
        component: () => import('@/pages/console/OrganizationsPage.vue'),
        meta: { title: 'nav.organizations', parent: 'home', nav: { icon: 'users', order: 10 }, permission: 'platform.organization.view' },
    },
    {
        path: 'console/organizations/:id',
        name: 'console-organization',
        component: () => import('@/pages/console/OrganizationPage.vue'),
        props: true,
        meta: { title: 'console.organization.title', parent: 'console-organizations', permission: 'platform.organization.view' },
    },
    {
        path: 'console/plans',
        name: 'console-plans',
        component: () => import('@/pages/console/PlansPage.vue'),
        meta: { title: 'nav.plans', parent: 'home', nav: { icon: 'grid', order: 11 }, permission: 'platform.plan.view' },
    },
    {
        path: 'console/signups',
        name: 'console-signups',
        component: () => import('@/pages/console/SignUpsPage.vue'),
        meta: { title: 'nav.signups', parent: 'home', nav: { icon: 'inbox', order: 12 }, permission: 'platform.signup.view' },
    },
    {
        path: 'console/signups/:id',
        name: 'console-signup',
        component: () => import('@/pages/console/SignUpPage.vue'),
        props: true,
        meta: { title: 'console.signups.detailTitle', parent: 'console-signups', permission: 'platform.signup.view' },
    },
    {
        path: 'console/implementation',
        name: 'console-implementation',
        component: () => import('@/pages/console/ImplementationPage.vue'),
        meta: { title: 'nav.implementation', parent: 'home', nav: { icon: 'checklist', order: 13 }, permission: 'platform.implementation.view' },
    },
    {
        path: 'console/implementation/:id',
        name: 'console-school-implementation',
        component: () => import('@/pages/console/SchoolImplementationPage.vue'),
        props: true,
        meta: { title: 'console.implementation.detailTitle', parent: 'console-implementation', permission: 'platform.implementation.view' },
    },
    {
        path: 'console/support-sessions',
        name: 'console-support-sessions',
        component: () => import('@/pages/console/SupportSessionsPage.vue'),
        meta: { title: 'nav.supportSessions', parent: 'home', nav: { icon: 'user', order: 14 }, permission: 'platform.impersonation.start' },
    },
    {
        path: 'subscription',
        name: 'subscription',
        component: () => import('@/pages/billing/SubscriptionPage.vue'),
        meta: { title: 'nav.subscription', parent: 'home', nav: { icon: 'file', order: 96 }, permission: 'billing.subscription.view' },
    },
    {
        path: 'audit-log',
        name: 'audit',
        component: () => import('@/pages/audit/AuditLogPage.vue'),
        meta: { title: 'nav.audit', parent: 'home', nav: { icon: 'history', order: 95 }, permission: 'audit.log.view' },
    },
    {
        path: 'access/support-sessions',
        name: 'support-sessions',
        component: () => import('@/pages/access/SupportSessionsPage.vue'),
        meta: { title: 'nav.supportSessions', parent: 'home', nav: { icon: 'user', order: 94 }, permission: 'access.impersonation.view' },
    },
    {
        path: 'account',
        name: 'account',
        component: () => import('@/pages/account/AccountPage.vue'),
        meta: { title: 'nav.account', parent: 'home' },
    },
    {
        path: 'dev/components',
        name: 'gallery',
        component: () => import('@/pages/dev/ComponentGallery.vue'),
        meta: { title: 'nav.gallery', parent: 'home', nav: { icon: 'grid', order: 999 }, feature: 'gallery' },
    },
    {
        path: 'no-access',
        name: 'forbidden',
        component: () => import('@/pages/ForbiddenPage.vue'),
        meta: { title: 'forbidden.title', parent: 'home' },
    },
];

const routes = [
    {
        path: '/',
        component: () => import('@/app/layouts/AppLayout.vue'),
        meta: { requiresAuth: true },
        children: appRoutes,
    },
    {
        path: '/sign-in',
        name: 'sign-in',
        component: () => import('@/pages/auth/SignIn.vue'),
        meta: { guestOnly: true },
    },
    {
        path: '/reset-password',
        name: 'reset-password',
        component: () => import('@/pages/auth/ResetPassword.vue'),
    },
    {
        path: '/auth/handoff',
        name: 'handoff',
        component: () => import('@/pages/auth/HandoffLanding.vue'),
    },
    {
        // The console's "Sign in as" link (decision 76).
        path: '/auth/impersonate',
        name: 'impersonate',
        component: () => import('@/pages/auth/ImpersonationLanding.vue'),
    },
    {
        // The public sign-up, on the app address (decision 74). No sign-in.
        path: '/sign-up',
        name: 'sign-up',
        component: () => import('@/pages/public/signup/SignUpStart.vue'),
    },
    {
        // The private link from the email; its key follows # in the address.
        path: '/sign-up/:id',
        name: 'sign-up-continue',
        component: () => import('@/pages/public/signup/SignUpContinue.vue'),
        props: true,
    },
    {
        // A printed document's QR code opens this, on the school's own address. No sign-in.
        path: '/verify/:code',
        name: 'verify-document',
        component: () => import('@/pages/public/VerifyDocument.vue'),
        props: true,
    },
    {
        path: '/status',
        name: 'system.status',
        component: () => import('@/pages/SystemStatus.vue'),
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('@/pages/NotFound.vue'),
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach(async (to) => {
    if (!to.meta.requiresAuth && !to.meta.guestOnly) {
        return true;
    }

    const session = useSessionStore();

    if (!session.checked) {
        try {
            await session.refresh();
        } catch {
            // The server is unreachable; the status page says why.
            return { name: 'system.status' };
        }
    }

    if (to.meta.requiresAuth && !session.signedIn) {
        return { name: 'sign-in', query: to.fullPath === '/' ? {} : { next: to.fullPath } };
    }

    if (to.meta.guestOnly && session.signedIn) {
        return { name: 'home' };
    }

    if (to.meta.feature && !session.feature(to.meta.feature)) {
        return { name: 'not-found', params: { pathMatch: to.path.slice(1).split('/') } };
    }

    if (to.meta.permission && !session.can(to.meta.permission)) {
        return { name: 'forbidden' };
    }

    return true;
});

export default router;
