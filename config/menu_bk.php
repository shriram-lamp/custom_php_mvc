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
                'module' => 'vendors',
                'label' => 'Vendors',
                'caption' => 'Company',
                'route' => '?model=vendors',
                'menu_icon' => 'ph-truck',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
            ],
            [
                'module' => 'purchases',
                'label' => 'Purchases',
                'caption' => 'Purchases',
                'route' => '?model=purchases',
                'menu_icon' => 'ph-shopping-cart',
                'menu_group' => 'operations',
                'menu_level' => 1,
                'menu_under' => 'operations',
                'always_show' => true
            ],
            [
                'module' => 'payments',
                'label' => 'Payments',
                'caption' => 'Payments',
                'route' => '?model=bill_payments',
                'menu_icon' => 'ph-currency-circle-dollar',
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
            ],
            [
                'module' => 'Expense Reimbursements',
                'label' => 'Expense Reimbursements',
                'caption' => 'Expense Reimbursements',
                'route' => '?model=expense_reimbursements',
                'menu_icon' => 'ph-wallet',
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
                'module' => 'cashbook_entries',
                'label' => 'Cashbook',
                'caption' => 'Cashbook',
                'route' => '?model=cashbook_entries',
                'menu_icon' => 'ph-wallet',
                'menu_group' => 'accounts',
                'menu_level' => 1,
                'menu_under' => 'accounts',
                'always_show' => true
            ],
            [
                'module' => 'bank_accounts',
                'label' => 'Banks',
                'caption' => 'Banks',
                'route' => '?model=bank_accounts',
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
            ]
            ,[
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
        'label' => 'Master Data',
        'module' => null,
        'route' => null,
        'menu_icon' => 'ph-database',
        'menu_group' => 'reference',
        'menu_level' => 0,
        'menu_under' => null,
        'children' => [
            [
                'module' => 'organisations',
                'label' => 'Firms',
                'caption' => 'Firms',
                'route' => '?model=organisations',
                'menu_icon' => 'ph-buildings',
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
                'module' => 'city',
                'label' => 'Cities',
                'caption' => 'Cities',
                'route' => '?model=city',
                'menu_icon' => 'ph-map-pin',
                'menu_group' => 'master-data',
                'menu_level' => 1,
                'menu_under' => 'master-data'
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
                'module' => 'users',
                'label' => 'Users',
                'caption' => 'Users',
                'route' => '?model=users',
                'menu_icon' => 'ph-users-three',
                'menu_group' => 'administration',
                'menu_level' => 1,
                'menu_under' => 'administration'
            ],
            [
                'module' => 'roles',
                'label' => 'User Roles',
                'caption' => 'User Roles',
                'route' => '?model=roles',
                'menu_icon' => 'ph-user-switch',
                'menu_group' => 'administration',
                'menu_level' => 1,
                'menu_under' => 'administration'
            ],
            [
                'module' => 'accessrights',
                'label' => 'Access Rights',
                'caption' => 'Access Rights',
                'route' => '?model=accessrights',
                'menu_icon' => 'ph-lock-key',
                'menu_group' => 'administration',
                'menu_level' => 1,
                'menu_under' => 'administration'
            ]
        ]
    ],
];
