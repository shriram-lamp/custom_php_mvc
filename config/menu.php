<?php

return [
    [
        'key' => 'main-dashboard',
        'label' => 'Dashboard',
        'module' => null,
        'route' => '/custom_php_mvc/public/index.php',
        'menu_icon' => 'ph-gauge',
        'menu_group' => 'core',
        'menu_level' => 0,
        'menu_under' => null,
        'always_show' => true,
    ],
    [
        'key' => 'operations',
        'label' => 'Operations',
        'module' => null,
        'route' => null,
        'menu_icon' => 'ph-briefcase',
        'menu_group' => 'operations',
        'menu_level' => 0,
        'menu_under' => null,
        'children' => [
            [
                'module' => 'companies',
                'label' => 'Companies',
                'caption' => 'Companies',
                'route' => '?model=companies',
                'menu_icon' => 'ph-truck',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations'
            ],
            [
                'module' => 'companies_bank_details',
                'label' => 'Company Bank Details',
                'caption' => 'Company Banks',
                'route' => '?model=companies_bank_details',
                'menu_icon' => 'ph-bank',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations'
            ],
            [
                'module' => 'vendors',
                'label' => 'Vendors',
                'caption' => 'Vendors',
                'route' => '?model=vendors',
                'menu_icon' => 'ph-truck',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations'
            ],
            [
                'module' => 'vendor_bank_details',
                'label' => 'Vendor Bank Details',
                'caption' => 'Vendor Banks',
                'route' => '?model=vendor_bank_details',
                'menu_icon' => 'ph-bank',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations'
            ],
           /* [
                'module' => 'bills',
                'label' => 'Expense Bills',
                'caption' => 'Expense Bills',
                'route' => '?model=bills',
                'menu_icon' => 'ph-file-text',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations'
            ],*/
            [
                'module' => 'bills_multi_company',
                'label' => 'Expense Bills',
                'caption' => 'Expense Bills',
                'route' => '?model=bills_multi_company',
                'menu_icon' => 'ph-files',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations',
                'always_show' => true
            ],
            [
                'module' => 'commission',
                'label' => 'Bills Receivables',
                'caption' => 'Bills Receivables',
                'route' => '?model=commission',
                'menu_icon' => 'ph-wallet-light',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations',
                'always_show' => true
            ],
            [
                'module' => 'payments',
                'label' => 'Payments',
                'caption' => 'Payments',
                'route' => '?model=payments',
                'menu_icon' => 'ph-currency-circle-dollar',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations',
                'always_show' => true
            ],
            [
                'module' => 'receipts',
                'label' => 'Receipts',
                'caption' => 'Receipts',
                'route' => '?model=receipts',
                'menu_icon' => 'ph-receipt',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations',
                'always_show' => true
            ],
            [
                'module' => 'debit_notes',
                'label' => 'Reimbursement',
                'caption' => 'Reimbursement',
                'route' => '?model=debit_notes',
                'menu_icon' => 'ph-arrow-u-down-left',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations',
                'always_show' => true
            ],
            [
                'module' => 'credit_notes',
                'label' => 'Credit Notes',
                'caption' => 'Credit Notes',
                'route' => '?model=credit_notes',
                'menu_icon' => 'ph-arrow-u-up-right',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations',
                'always_show' => true
            ],
            [
                'module' => 'expenses',
                'label' => 'Expenses',
                'caption' => 'Expenses',
                'route' => '?model=expenses',
                'menu_icon' => 'ph-receipt',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations',
                'always_show' => true
            ]
        ]
    ],
    [
        'key' => 'accounts',
        'label' => 'Accounts',
        'module' => null,
        'route' => null,
        'menu_icon' => 'ph-books',
        'menu_group' => 'accounts',
        'menu_level' => 0,
        'menu_under' => null,
        'children' => [
            [
                'module' => 'cashbook',
                'label' => 'Cashbook',
                'caption' => 'Cashbook',
                'route' => '?model=cashbook',
                'menu_icon' => 'ph-wallet',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'banks',
                'label' => 'Banks',
                'caption' => 'Banks',
                'route' => '?model=banks',
                'menu_icon' => 'ph-bank',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'payment_methods',
                'label' => 'Payment Methods',
                'caption' => 'Payment Methods',
                'route' => '?model=payment-methods',
                'menu_icon' => 'ph-credit-card',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'ledgers',
                'label' => 'Ledgers',
                'caption' => 'Ledgers',
                'route' => '?model=ledgers',
                'menu_icon' => 'ph-notebook',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'account_groups',
                'label' => 'Account Groups',
                'caption' => 'Account Groups',
                'route' => '?model=account_groups',
                'menu_icon' => 'ph-tree-structure',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'trial_balance',
                'label' => 'Trial Balance',
                'caption' => 'Trial Balance',
                'route' => '?model=trial_balance',
                'menu_icon' => 'ph-calculator',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'profit_loss',
                'label' => 'P&L Statement',
                'caption' => 'Profit & Loss',
                'route' => '?model=profit-loss',
                'menu_icon' => 'ph-chart-line',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'balance_sheet',
                'label' => 'Balance Sheet',
                'caption' => 'Balance Sheet',
                'route' => '?model=balance-sheet',
                'menu_icon' => 'ph-scales',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'entries',
                'label' => 'Entries',
                'caption' => 'Entries',
                'route' => '?model=entries',
                'menu_icon' => 'ph-list-checks',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'accounting',
                'label' => 'Accounting Hub',
                'caption' => 'Accounting',
                'route' => '?model=accounting',
                'menu_icon' => 'ph-notebook',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ]
        ]
    ],
    [
        'key' => 'master-data',
        'label' => 'Masters',
        'module' => null,
        'route' => null,
        'menu_icon' => 'ph-database',
        'menu_group' => 'reference',
        'menu_level' => 0,
        'menu_under' => null,
        'children' => [
            [
                'module' => 'master_city',
                'label' => 'Cities',
                'caption' => 'Cities',
                'route' => '?model=master_city',
                'menu_icon' => 'ph-map-pin',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'designations',
                'label' => 'Designations',
                'caption' => 'Designations',
                'route' => '?model=designations',
                'menu_icon' => 'ph-armchair',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'departments',
                'label' => 'Departments',
                'caption' => 'Departments',
                'route' => '?model=departments',
                'menu_icon' => 'ph-tree-structure',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'master_items',
                'label' => 'Expenses Heads',
                'caption' => 'Expenses Heads',
                'route' => '?model=master_items',
                'menu_icon' => 'ph-cube',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'expenses_item_master',
                'label' => 'Office Expenses ',
                'caption' => 'Office Expenses',
                'route' => '?model=expenses_item_master',
                'menu_icon' => 'ph-list-bullets',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'receivable_heads',
                'label' => 'Receivable Heads',
                'caption' => 'Receivable Heads',
                'route' => '?model=receivable_heads',
                'menu_icon' => 'ph-wallet',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'hsn_sac',
                'label' => 'HSN/SAC',
                'caption' => 'HSN/SAC',
                'route' => '?model=hsn_sac',
                'menu_icon' => 'ph-barcode',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'tax_master',
                'label' => 'Tax Master',
                'caption' => 'Tax Master',
                'route' => '?model=tax_master',
                'menu_icon' => 'ph-percent',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'tax_rate_master',
                'label' => 'Tax Rate Master',
                'caption' => 'Tax Rate Master',
                'route' => '?model=tax_rate_master',
                'menu_icon' => 'ph-percent',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'payment_mode_master',
                'label' => 'Payment Mode',
                'caption' => 'Payment Mode',
                'route' => '?model=payment_mode_master',
                'menu_icon' => 'ph-credit-card',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ]
        ]
    ],
    [
        'key' => 'administration',
        'label' => 'Administration',
        'module' => null,
        'route' => null,
        'menu_icon' => 'ph-identification-badge',
        'menu_group' => 'core',
        'menu_level' => 0,
        'menu_under' => null,
        'children' => [
            [
                'module' => 'organisations',
                'label' => 'Firms',
                'caption' => 'Firms',
                'route' => '?model=organisations',
                'menu_icon' => 'ph-buildings',
                'menu_group' => 'administration',
                'menu_level' => 1,
                'menu_under' => 'administration'
            ],
            [
                'module' => 'org_bank_details',
                'label' => 'Banks',
                'caption' => 'Banks',
                'route' => '?model=org_bank_details',
                'menu_icon' => 'ph-bank',
                'menu_group' => 'administration',
                'menu_level' => 1,
                'menu_under' => 'administration'
            ],
            [
                'module' => 'org_branch',
                'label' => 'Branches',
                'caption' => 'Branches',
                'route' => '?model=org_branch',
                'menu_icon' => 'ph-share-network',
                'menu_group' => 'administration',
                'menu_level' => 1,
                'menu_under' => 'administration'
            ],
            [
                'module' => 'employee',
                'label' => 'Employees',
                'caption' => 'Employees',
                'route' => '?model=employee',
                'menu_icon' => 'ph-user-list',
                'menu_group' => 'administration',
                'menu_level' => 1,
                'menu_under' => 'administration'
            ]
        ]
    ],
    [
        'key' => 'reports',
        'label' => 'Reports',
        'module' => null,
        'route' => null,
        'menu_icon' => 'ph-chart-bar',
        'menu_group' => 'core',
        'menu_level' => 0,
        'menu_under' => null,
        'children' => [
            [
                'module' => 'commission',
                'label' => 'Sales',
                'caption' => 'Sales',
                'route' => '?model=commission&action=salesReport',
                'menu_icon' => 'ph-chart-line-up',
                'menu_group' => 'reports',
                'menu_level' => 1,
                'menu_under' => 'reports',
                'always_show' => true
            ],
            [
                'module' => 'ledgers',
                'label' => 'Company Ledgers',
                'caption' => 'Company Ledgers',
                'route' => '?model=ledgers&action=companyLedgers',
                'menu_icon' => 'ph-buildings',
                'menu_group' => 'reports',
                'menu_level' => 1,
                'menu_under' => 'reports',
                'always_show' => true
            ],
            [
                'module' => 'ledgers',
                'label' => 'Vendor Ledgers',
                'caption' => 'Vendor Ledgers',
                'route' => '?model=ledgers&action=vendorLedgers',
                'menu_icon' => 'ph-truck',
                'menu_group' => 'reports',
                'menu_level' => 1,
                'menu_under' => 'reports',
                'always_show' => true
            ],
            [
                'module' => 'tax_report',
                'label' => 'Tax Register',
                'caption' => 'Tax Register',
                'route' => '?model=tax_report',
                'menu_icon' => 'ph-calculator',
                'menu_group' => 'reports',
                'menu_level' => 1,
                'menu_under' => 'reports',
                'always_show' => true
            ]
        ]
    ],
    [
        'key' => 'users-roles',
        'label' => 'Users & Roles',
        'module' => null,
        'route' => null,
        'menu_icon' => 'ph-users-three',
        'menu_group' => 'core',
        'menu_level' => 0,
        'menu_under' => null,
        'children' => [
            [
                'module' => 'roles',
                'label' => 'User Roles',
                'caption' => 'User Roles',
                'route' => '?model=roles',
                'menu_icon' => 'ph-user-switch',
                'menu_group' => 'users-roles',
                'menu_level' => 1,
                'menu_under' => 'users-roles'
            ],
            [
                'module' => 'users',
                'label' => 'Users',
                'caption' => 'Users',
                'route' => '?model=users',
                'menu_icon' => 'ph-users-three',
                'menu_group' => 'users-roles',
                'menu_level' => 1,
                'menu_under' => 'users-roles'
            ],
            [
                'module' => 'accessrights',
                'label' => 'Access Rights',
                'caption' => 'Access Rights',
                'route' => '?model=accessrights',
                'menu_icon' => 'ph-lock-key',
                'menu_group' => 'users-roles',
                'menu_level' => 1,
                'menu_under' => 'users-roles'
            ],
            [
                'module' => 'approval_matrix',
                'label' => 'Approval Matrix',
                'caption' => 'Approval Matrix',
                'route' => '?model=approval_matrix',
                'menu_icon' => 'ph-flow-arrow',
                'menu_group' => 'users-roles',
                'menu_level' => 1,
                'menu_under' => 'users-roles',
                'always_show' => true
            ]
        ]
    ],
];
