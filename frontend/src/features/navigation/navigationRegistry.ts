export type NavigationItem = {
  key: string;
  labelKey: string;
  href: string;
  icon: string;
  permission?: string;
  implemented: boolean;
  children?: NavigationItem[];
};

type NavigationGroup = [key: string, labelKey: string, items: string[]];

const groups: NavigationGroup[] = [
  ['overview', 'navigation.overview', ['dashboard', 'analytics', 'activities']],
  ['organization', 'navigation.organization', ['schools', 'tenants', 'school-profile', 'branches', 'departments', 'academic-years']],
  ['people', 'navigation.people', ['students', 'teachers', 'guardians', 'employees', 'enrollment']],
  ['academic', 'navigation.academic', ['grades', 'classes', 'sections', 'subjects', 'curriculum', 'academic-terms']],
  ['attendance', 'navigation.attendanceAndTimetable', ['student-attendance', 'teacher-attendance', 'attendance-reports', 'timetable', 'classroom-scheduling']],
  ['examinations', 'navigation.examinations', ['examinations', 'exam-schedule', 'marks-entry', 'grading', 'gpa', 'cgpa', 'results', 'transcripts', 'certificates']],
  ['lms', 'navigation.learningManagement', ['courses', 'modules', 'lessons', 'learning-materials', 'assignments', 'submissions', 'quizzes', 'question-banks', 'learning-progress']],
  ['admissions', 'navigation.admissions', ['applications', 'admission-review', 'admission-approval', 'admission-enrollment', 'student-transfers']],
  ['finance', 'navigation.finance', ['fee-structures', 'student-billing', 'invoices', 'payments', 'receipts', 'discounts', 'scholarships', 'refunds', 'outstanding-balances']],
  ['accounting', 'navigation.accounting', ['chart-of-accounts', 'journal-entries', 'general-ledger', 'trial-balance', 'income-statement', 'balance-sheet', 'cash-flow']],
  ['hr', 'navigation.humanResources', ['hr-employees', 'hr-departments', 'staff-attendance', 'leave-management', 'payroll', 'salary-management']],
  ['library', 'navigation.library', ['books', 'book-categories', 'authors', 'borrowing', 'returns', 'library-reports']],
  ['transport', 'navigation.transport', ['vehicles', 'drivers', 'routes', 'transport-student-assignments', 'transport-fees']],
  ['hostel', 'navigation.hostel', ['hostel-buildings', 'rooms', 'beds', 'hostel-allocation', 'hostel-fees']],
  ['inventory', 'navigation.inventoryAndPurchasing', ['products', 'product-categories', 'suppliers', 'warehouses', 'stock-movements', 'purchase-orders', 'stock-reports']],
  ['assets', 'navigation.fixedAssets', ['asset-register', 'asset-categories', 'depreciation', 'asset-maintenance', 'asset-disposal']],
  ['health', 'navigation.healthOperations', ['student-health-profiles', 'medical-records', 'clinic-visits', 'health-reports']],
  ['communication', 'navigation.communication', ['messages', 'notifications', 'announcements', 'support']],
  ['website', 'navigation.websiteAndCms', ['website-pages', 'media-library', 'news', 'events', 'public-admissions', 'contact-messages']],
  ['reports', 'navigation.reports', ['student-reports', 'academic-reports', 'attendance-reports-all', 'examination-reports', 'finance-reports', 'accounting-reports', 'hr-reports', 'operational-reports']],
  ['ai', 'navigation.aiIntelligence', ['ai-assistant', 'academic-insights', 'knowledge-base', 'rag-integration']],
  ['administration', 'navigation.administration', ['users', 'roles', 'permissions', 'tenant-management', 'branch-management', 'security', 'audit-logs', 'system-settings']],
];

/** Runtime availability and permissions are resolved by Laravel's catalog. */
const providerUnavailable = new Set(['ai-assistant', 'rag-integration']);

export const navigationRegistry: NavigationItem[] = groups.map(([key, labelKey, items]) => ({
  key,
  labelKey,
  href: key === 'overview' ? '#' : `#${key}`,
  icon: key,
  implemented: true,
  children: items.map((item) => ({
    key: item,
    labelKey: `navigation.${item}`,
    href: item === 'dashboard' ? '#' : `#module/${item}`,
    icon: item,
    // These entries remain visible in the inventory so the missing provider
    // boundary is explicit, but they must not be described as implemented.
    implemented: !providerUnavailable.has(item),
  })),
}));
