<?php

return [
    'start' => [
        'title' => 'Getting started',
        'summary' => 'Signing in, password, and the bottom menu.',
        'steps' => [
            'Sign in with the username or email and password from HR.',
            'If asked, create a new password first.',
            'Bottom menu: Home, Activity, Inbox, and Profile.',
            'Other features open from the "Main Menu" on Home.',
            'Change your password at any time from Profile.',
            'To sign out, open Profile and press "Sign out". Always sign out on a shared device.',
        ],
        'notes' => ['Forgot your password? Ask HR or your administrator.', 'Never share your password.'],
    ],
    'home' => [
        'title' => 'Home',
        'summary' => 'Attendance summary and the schedule for today.',
        'steps' => [
            'The percentage ring shows attendance this month.',
            'Check the shift for today, then press Clock In to open attendance.',
            '"Main Menu" opens Attendance, Schedule, Work Report, Requests, and more.',
            'The "Work Schedule" card shows your next shift and location.',
        ],
    ],
    'attendance' => [
        'title' => 'Attendance (Clock In and Clock Out)',
        'summary' => 'How to clock in and out, and ask for a correction.',
        'steps' => [
            'Open Attendance and allow location access when your phone or browser asks.',
            'If a selfie is required, take a photo of your face at that moment.',
            'Press "Clock In" when you start work.',
            'Press "Clock Out" when you finish, on the same page.',
            'Forgot or wrong time: "Request a correction", enter the date and times, a reason, and attach evidence.',
            'Check "Last 14 days" and "My correction requests".',
        ],
        'notes' => [
            'Clock in opens shortly before your shift and only when your schedule is published.',
            'You cannot clock in on a day off or on approved leave.',
            'Outside the site radius, attendance is flagged for review or refused, depending on settings.',
            'The server time is used, not your phone clock. Location is only read when you record attendance.',
            'For night shifts, the work date is the date the shift starts.',
        ],
    ],
    'schedule' => [
        'title' => 'Schedule',
        'summary' => 'Viewing published shifts.',
        'steps' => [
            'Open Schedule from the Main Menu.',
            'Move between periods to see earlier or later days.',
            'Note the hours, location, and the "Updated" mark.',
        ],
        'notes' => ['If the schedule is empty or wrong, contact your supervisor or schedule admin.'],
    ],
    'work_report' => [
        'title' => 'Work report',
        'summary' => 'Filling in and sending the daily report.',
        'steps' => [
            'Open Work Report, choose the date, then "Fill in".',
            'Complete the fields and add the requested number of photos.',
            '"Save draft" if you are not finished.',
            '"Send report" to have it checked.',
            'If it is returned, read the reviewer note, fix it, and send it again.',
        ],
        'notes' => ['Reports can only be filled in for a limited time after the work date.'],
    ],
    'leave' => [
        'title' => 'Leave and permits',
        'summary' => 'Applying for leave and following your balance.',
        'steps' => [
            'Open Requests and choose the Leave tab.',
            'Check your balance.',
            '"Request leave": type, start and end dates, reason, and an attachment if required.',
            'Press "Submit", then follow the status under "My requests".',
            'A waiting request can be cancelled with "Withdraw"; a returned one is fixed and sent again.',
        ],
        'notes' => ['Scheduled days off are not counted. Balances are granted by HR.'],
    ],
    'overtime' => [
        'title' => 'Overtime',
        'summary' => 'Submitting an overtime plan and recording actual hours.',
        'steps' => [
            'Open Requests and choose the Overtime tab.',
            '"Request overtime": date, start and end times, reason, then "Send".',
            'Wait for approval.',
            'After the work, clock out, then "Record actual hours". If attendance does not cover it, enter the real times and attach evidence.',
            'Wait for your supervisor to verify.',
        ],
        'notes' => ['Only verified overtime is counted in payroll.'],
    ],
    'reimbursement' => [
        'title' => 'Reimbursement',
        'summary' => 'Getting back work expenses you paid yourself.',
        'steps' => [
            'Open Requests and choose the claims tab.',
            '"New claim": category, expense date, amount, description, and evidence (PDF, JPG, PNG).',
            'Press "Submit" and follow the status.',
            'If returned, fix it then "Resubmit".',
        ],
        'notes' => ['One piece of evidence can only be paid once.'],
    ],
    'kpi' => [
        'title' => 'KPI and performance results',
        'summary' => 'Viewing your targets and results.',
        'steps' => [
            'Open KPI to see the targets for the current month.',
            'Actual values and scores appear after publication.',
            'Press "View review result" for feedback and the improvement plan.',
        ],
        'notes' => ['Unpublished results are not visible yet.'],
    ],
    'payslip' => [
        'title' => 'Payslips',
        'summary' => 'Opening and downloading payslips.',
        'steps' => [
            'Open Payroll & Tax from the Main Menu.',
            'Choose a period to see the details.',
            'Press "Download PDF" if you need to keep it.',
        ],
        'notes' => ['A payslip appears once published. Send pay questions through a Helpdesk ticket in the salary category.'],
    ],
    'tax_benefit' => [
        'title' => 'Tax and benefits',
        'summary' => 'Your tax data and programme enrolment.',
        'steps' => [
            'From Payroll & Tax, open Tax or Benefits.',
            'Check the amounts per period and your member numbers.',
            'If something is wrong, send a Helpdesk ticket.',
        ],
    ],
    'contracts' => [
        'title' => 'Contracts',
        'summary' => 'Reading your employment contract.',
        'steps' => [
            'Open Contracts from the Main Menu.',
            'Choose a contract to read it and check its period.',
            'Download it if you need to keep a copy.',
        ],
        'notes' => ['A contract appears after HR sends it.'],
    ],
    'documents' => [
        'title' => 'My documents',
        'summary' => 'Documents issued to you.',
        'steps' => [
            'Open Activity, then "My Documents".',
            'Choose a document to open or download it.',
        ],
        'notes' => ['Download links expire quickly and work only for you.'],
    ],
    'assets' => [
        'title' => 'My assets',
        'summary' => 'Uniforms and equipment you hold.',
        'steps' => [
            'Open Activity, then "My Assets".',
            'Check the items recorded under your name.',
            'Return items or report damage to the asset officer.',
        ],
    ],
    'training' => [
        'title' => 'My training',
        'summary' => 'Training schedule and certificates.',
        'steps' => [
            'Open Activity, then "My Training".',
            'See the training assigned to you and its dates.',
            'Download certificates and watch their expiry dates.',
        ],
    ],
    'offboarding' => [
        'title' => 'My exit process',
        'summary' => 'Status when an exit process is recorded for you.',
        'steps' => [
            'Open Activity, then "My Exit Process".',
            'Check your last working day and the checklist.',
            'Save the payslips and documents you need before your last working day.',
        ],
        'notes' => ['Your account is switched off after your last working day.'],
    ],
    'helpdesk' => [
        'title' => 'Helpdesk',
        'summary' => 'Asking a question or reporting a problem.',
        'steps' => [
            'Open Helpdesk, then "New ticket".',
            'Choose a category, write a subject and message, attach a file if needed, then "Send".',
            'Reply if the agent asks for information.',
            'Once resolved, close the ticket, or reopen it if the problem remains.',
        ],
        'notes' => ['Use the confidential complaint category for sensitive matters.'],
    ],
    'inbox' => [
        'title' => 'Inbox',
        'summary' => 'Notifications about your requests and schedule.',
        'steps' => [
            'Open the Inbox from the bottom menu or the bell.',
            'Press "Open" to go to the related page.',
            'Use "Mark all as read" when you are done.',
        ],
    ],
];
