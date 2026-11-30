<?php

return [

    'app' => [
        'name' => 'SMS HRIS',
        'company' => 'PT Sadawira Multi Solusi',
        'tagline' => 'Human Resource & Workforce Management System',
    ],

    'portal' => [
        'management' => 'Management',
        'employee' => 'Employee',
        'career' => 'Career',
    ],

    'nav' => [
        'main' => 'Main navigation',
        'breadcrumb' => 'Breadcrumb',
        'quick_access' => 'Quick access',
        'coming_soon' => 'Coming soon',

        'management' => [
            'dashboard' => 'Dashboard',
            'inbox' => 'Inbox',
            'people_organization' => 'People & Organization',
            'clients_projects' => 'Clients & Projects',
            'time' => 'Time',
            'work_kpi' => 'Work & KPI',
            'recruitment' => 'Recruitment',
            'compensation' => 'Compensation',
            'hr_administration' => 'HR Administration',
            'helpdesk' => 'Helpdesk',
            'reports' => 'Reports',
            'settings' => 'Settings',
            'guide' => 'Guide',
        ],

        'employee' => [
            'home' => 'Home',
            'activity' => 'Activity',
            'attendance' => 'Attendance',
            'schedule' => 'Schedule',
            'work_report' => 'Work Report',
            'requests' => 'Requests',
            'kpi' => 'KPI',
            'payroll_tax' => 'Payroll & Tax',
            'contracts' => 'Contracts',
            'helpdesk' => 'Helpdesk',
            'profile' => 'Profile',
            'inbox' => 'Inbox',
        ],

        'career' => [
            'jobs' => 'Jobs',
            'job_detail' => 'Job Detail',
            'apply' => 'Apply',
            'my_applications' => 'My Applications',
            'profile' => 'Profile',
        ],
    ],

    'actions' => [
        'cancel' => 'Cancel',
        'collapse_menu' => 'Collapse menu',
        'sign_in' => 'Sign in',
        'open_menu' => 'Open menu',
        'close_menu' => 'Close menu',
        'skip_to_content' => 'Skip to main content',
    ],

    'status' => [
        'pending' => 'Pending',
        'approved' => 'Approved',
        'new' => 'New',
        'rejected' => 'Rejected',
    ],

    'ui' => [
        'loading' => 'Loading…',
        'required' => 'required',
        'unavailable' => 'Not available yet',
        'trend_up' => 'up',
        'trend_down' => 'down',
        'trend_flat' => 'unchanged',
        'show_password' => 'Show password',
        'hide_password' => 'Hide password',
        'reference_id' => 'Reference ID: :id',
        'transaction_id' => 'Transaction ID: :id',
        'error_title' => 'Something went wrong',
        'empty_no_data_title' => 'No data yet',
        'empty_no_data_body' => 'Data will appear here once it is created.',
        'empty_no_results_title' => 'No results',
        'empty_no_results_body' => 'Nothing matches the current filters. Change the keyword or reset the filters.',
        'search' => 'Search',
        'search_placeholder' => 'Search…',
        'search_global_placeholder' => 'Search employees, projects, or reports…',
        'notifications' => 'Notifications',
        'job_search' => 'Search jobs',
        'job_search_placeholder' => 'Search job positions…',
        'apply' => 'Apply',
        'all' => 'All',
        'choose' => 'Choose…',
        'toggle_branch' => 'Expand or collapse branch :name',
        'reset_filters' => 'Reset filters',
        'sort_by' => 'Sort by :column',
        'results_none' => '0 results',
        'showing' => 'Showing :from–:to of :total results',
        'pagination' => 'Result pages',
        'previous' => 'Previous',
        'next' => 'Next',
        'page_of' => 'Page :page of :last',
        'object' => 'Item',
        'impact' => 'Impact',
        'reason' => 'Reason',
        'reason_hint' => 'The reason is recorded in the audit log (at least 5 characters).',
        'chart_unavailable' => 'Chart data is not available for this period yet.',
    ],

    'errors' => [
        'check_fields' => 'Please check the following',
        'stale' => 'Someone else changed this record after you opened it, so your save was cancelled. Check the latest data on this page, then save again.',
        'home' => 'Go to home',
        '403' => ['title' => 'Access denied', 'body' => 'You do not have permission to open this page.'],
        '404' => ['title' => 'Page not found', 'body' => 'The page you are looking for does not exist or is not available to your account.'],
        '419' => ['title' => 'Session expired', 'body' => 'The page expired. Reload the page and try again.'],
        '500' => ['title' => 'Something went wrong on the server', 'body' => 'Your action may not have been saved. Check the data before retrying, and include the reference ID when you report it.'],
        '429' => ['title' => 'Too many requests', 'body' => 'Wait a moment before trying again.'],
    ],

    'people' => [
        'employees' => 'Employees',
        'organization' => 'Organization',
    ],

    'clients' => [
        'clients' => 'Clients',
        'projects' => 'Projects',
        'sites' => 'Sites',
        'placements' => 'Placements',
        'manpower' => 'Manpower',
    ],

    'attendance' => [
        'daily' => 'Daily',
        'recap' => 'Summary',
        'corrections' => 'Corrections',
        'import' => 'Import',
        'policies' => 'Policies',
    ],

    'leave' => [
        'requests' => 'Requests',
        'calendar' => 'Calendar',
        'balances' => 'Balances',
        'types' => 'Leave types',
        'recap' => 'Summary',
    ],

    'overtime' => [
        'requests' => 'Requests',
        'export' => 'Payroll export',
    ],

    'module_tabs' => [
        'pay' => 'Payroll',
        'tax' => 'Tax',
        'ben' => 'Benefits',
        'rei' => 'Reimbursement',
        'onb' => 'Onboarding',
        'ctr' => 'Contracts',
        'documents' => 'Documents',
        'off' => 'Offboarding',
        'trn' => 'Training',
        'ast' => 'Assets',
        'ats' => 'Vacancies',
        'asm' => 'Assessments',
    ],

    'portals' => [
        'client' => 'Client Portal',
    ],

    'requests' => [
        'reimbursement' => 'Claims',
        'leave' => 'Leave',
        'overtime' => 'Overtime',
    ],

    'home' => [
        'greeting' => 'Hi, :name!',
        'month_title' => 'Attendance This Month',
        'work_days' => ':count Work Days',
        'ratio' => ':present of :scheduled scheduled days',
        'no_rate' => 'Rate not available yet',
        'today_shift' => 'Today\'s shift: :time',
        'today_off' => 'Day off today',
        'no_schedule_today' => 'No schedule for today',
        'menu_title' => 'Main Menu',
        'schedule_title' => 'Work Schedule',
        'see_all' => 'See all',
        'no_next_shift' => 'No published shift yet',
        'unlinked_title' => 'Account not linked',
        'unlinked_body' => 'This account is not linked to an employee record. Contact HR.',
    ],

    'work' => [
        'performance' => 'Performance reviews',
        'kpi' => 'KPI assessments',
        'kpi_templates' => 'KPI templates',
        'reports' => 'Work reports',
        'templates' => 'Report templates',
        'applicable' => 'Applies to employee',
    ],

    'time' => [
        'overtime' => 'Overtime',
        'leave' => 'Leave',
        'attendance' => 'Attendance',
        'schedules' => 'Schedules',
        'publish' => 'Publish',
        'templates' => 'Shift templates',
        'patterns' => 'Patterns & holidays',
        'import' => 'Import',
    ],

    'settings' => [
        'config' => 'Configuration',
        'title' => 'Settings',
        'access' => 'Access & roles',
        'workflows' => 'Approval workflows',
        'notifications' => 'Notifications',
        'audit' => 'Audit',
    ],

    'feedback' => [
        'denied' => 'You are not authorised to do this.',
        'duplicate' => 'This request was already processed.',
    ],

    'locale' => [
        'switch' => 'Change language',
        'id' => 'Bahasa Indonesia',
        'en' => 'English',
    ],

];
