<?php

return [
    'events' => [
        'trn' => [
            'training' => [
                'assigned' => [
                    'title' => 'Training assigned',
                    'body' => 'You have been assigned to training :request.',
                ],
            ],
            'certificate' => [
                'expiring' => [
                    'title' => 'Certificate needs renewal',
                    'body' => 'Certificate :request is expiring or has expired.',
                ],
            ],
        ],
        'rei' => [
            'claim' => [
                'paid' => [
                    'title' => 'Claim paid',
                    'body' => 'Claim :request has been paid.',
                ],
            ],
        ],
        'hlp' => [
            'ticket' => [
                'new' => [
                    'title' => 'New ticket',
                    'body' => 'Ticket :request joined your queue.',
                ],
                'reply' => [
                    'title' => 'Ticket reply',
                    'body' => 'Ticket :request has a new reply.',
                ],
                'assigned' => [
                    'title' => 'Ticket assigned',
                    'body' => 'Ticket :request was assigned to you.',
                ],
                'status' => [
                    'title' => 'Ticket status changed',
                    'body' => 'The status of ticket :request changed.',
                ],
                'escalated' => [
                    'title' => 'Ticket escalated',
                    'body' => 'Ticket :request needs attention.',
                ],
            ],
        ],
        'pay' => [
            'slip' => [
                'published' => [
                    'title' => 'Payslip available',
                    'body' => 'Your payslip is now available.',
                ],
            ],
        ],
        'ctr' => [
            'contract' => [
                'sent' => [
                    'title' => 'Contract sent',
                    'body' => 'A contract is waiting for you. Open Contracts.',
                ],
                'expiring' => [
                    'title' => 'Contract expiring',
                    'body' => 'A contract is about to expire. Open Contracts.',
                ],
            ],
        ],
        'car' => [
            'interview' => [
                'scheduled' => [
                    'title' => 'Interview scheduled',
                    'body' => 'An interview has been scheduled for your application. Open My applications.',
                ],
            ],
            'offer' => [
                'available' => [
                    'title' => 'Job offer',
                    'body' => 'You have an offer for your application. Open My applications.',
                ],
            ],
            'application' => [
                'received' => [
                    'title' => 'Application received',
                    'body' => 'We have received your application. Open My applications to see its reference number.',
                ],
            ],
        ],
        'per' => [
            'review' => [
                'published' => [
                    'title' => 'Review result available',
                    'body' => 'Your performance review result is now available.',
                ],
            ],
        ],
        'shf' => [
            'schedule' => [
                'published' => [
                    'title' => 'Schedule published',
                    'body' => ':count dates in your schedule were published or changed. Open Schedule to see them.',
                ],
            ],
            'shift' => [
                'reminder' => [
                    'title' => 'Shift reminder',
                    'body' => 'You have an upcoming shift. Open Schedule to see it.',
                ],
            ],
        ],
        'document' => [
            'rejected' => [
                'title' => 'Document rejected',
                'body' => 'Your :type file was rejected by the security scan and was not kept. Upload a safe file again.',
            ],
        ],
        'approval' => [
            'task' => [
                'assigned' => [
                    'title' => 'New approval task',
                    'body' => ':requester submitted :type. Step: :step. Open the task to review.',
                ],
                'reminder' => [
                    'title' => 'Approval task reminder',
                    'body' => ':type is still waiting for your decision.',
                ],
            ],
            'request' => [
                'approved' => [
                    'title' => 'Request approved',
                    'body' => 'Your :type was approved.',
                ],
                'rejected' => [
                    'title' => 'Request rejected',
                    'body' => 'Your :type was rejected. See the reason in the request details.',
                ],
                'returned' => [
                    'title' => 'Request returned',
                    'body' => 'Your :type was returned for revision.',
                ],
                'cancelled' => [
                    'title' => 'Request cancelled',
                    'body' => ':type was cancelled.',
                ],
            ],
            'delegation' => [
                'granted' => [
                    'title' => 'Approval delegation',
                    'body' => ':delegator delegated approvals to you.',
                ],
            ],
        ],
    ],
    'ui' => [
        'title' => 'Inbox',
        'filter' => 'Filter notifications',
        'all' => 'All',
        'only_unread' => 'Unread',
        'mark_all' => 'Mark all as read',
        'mark_read' => 'Mark as read',
        'open' => 'Open',
        'unread' => 'Unread',
        'unread_count' => ':count unread',
        'all_read' => 'All notifications marked as read.',
        'empty_title' => 'No notifications',
        'empty_body' => 'Task notifications and the status of your requests appear here.',
        'empty_unread_title' => 'All caught up',
        'empty_unread_body' => 'There are no unread notifications.',
        'approvals_link' => 'Open approvals',
        'log_title' => 'Delivery log',
        'log_description' => 'Delivery status of notifications on external channels. The inbox stays the source of truth; a delivery failure never cancels a transaction.',
        'time' => 'Time',
        'event' => 'Event',
        'recipient' => 'Recipient',
        'channel' => 'Channel',
        'status' => 'Status',
        'attempts' => 'Attempts',
        'error' => 'Error',
        'actions' => 'Actions',
        'retry' => 'Retry',
        'retried' => 'Delivery requeued.',
        'email_pref' => 'Also receive notifications by email',
        'email_pref_note' => 'Emails only contain a short notice and a link to the inbox.',
        'preferences' => 'Notification preferences',
        'save' => 'Save',
    ],
    'status' => [
        'queued' => 'Queued',
        'retry' => 'Retrying',
        'delivered' => 'Delivered',
        'failed' => 'Failed',
        'dead_letter' => 'Dead letter',
    ],
    'errors' => [
        'not_retryable' => 'This delivery cannot be retried in its current status.',
    ],
    'mail' => [
        'body' => 'You have a new notification in SMS HRIS. Open the inbox to see the details.',
        'action' => 'Open inbox',
    ],
];
