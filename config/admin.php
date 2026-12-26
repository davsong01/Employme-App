<?php

return [
    'menus' => [
            // Menus
            // [
            //     'id' => 1,
            //     'name' => 'Admin Dashboard',
            //     'route' => 'home',
            //     'type' => 'menu',
            //     'order' => 1,
            //     'parentId' => null
            // ],
            [
                'id' => 2,
                'name' => 'Participants',
                'route' => 'users.index',
                'type' => 'menu',
                'order' => 2,
                'icon_class' => 'fa fa-users',
                'parentId' => null
            ],
            // Student Management
            [
                'id' => 20,
                'name' => 'Add New Participant',
                'route' => 'users.create',
                'type' => 'access',
                'order' => 1,
                'parentId' => 2
            ],
            [
                'id' => 21,
                'name' => 'View Participant',
                'route' => 'users.edit',
                'type' => 'access',
                'order' => 2,
                'parentId' => 2
            ],
            [
                'id' => 22,
                'name' => 'Update Participant',
                'route' => 'users.update',
                'type' => 'access',
                'order' => 3,
                'parentId' => 2
            ],
            [
                'id' => 23,
                'name' => 'Peek Participant',
                'route' => 'impersonate',
                'type' => 'access',
                'order' => 4,
                'parentId' => 2
            ],
            [
                'id' => 24,
                'name' => 'Delete Participant',
                'route' => 'users.destroy',
                'type' => 'access',
                'order' => 5,
                'parentId' => 2
            ],
            [
                'id' => 3,
                'name' => 'Staff Management',
                'route' => 'teachers.index',
                'type' => 'menu',
                'order' => 3,
                'icon_class' => 'fas fas fa-user',
                'parentId' => null
            ],
            [
                'id' => 31,
                'name' => 'Add Staff',
                'route' => 'teachers.create',
                'type' => 'access',
                'order' => 1,
                'parentId' => 3
            ],
            [
                'id' => 32,
                'name' => 'View Staff',
                'route' => 'teachers.edit',
                'type' => 'access',
                'order' => 2,
                'parentId' => 3
            ],
            [
                'id' => 33,
                'name' => 'Update Staff',
                'route' => 'teachers.update',
                'type' => 'access',
                'order' => 3,
                'parentId' => 3
            ],
            [
                'id' => 34,
                'name' => 'Peek Staff',
                'route' => 'admin-impersonate',
                'type' => 'access',
                'order' => 4,
                'parentId' => 3
            ],
            [
                'id' => 35,
                'name' => 'Delete Staff',
                'route' => 'teachers.destroy',
                'type' => 'access',
                'order' => 5,
                'parentId' => 3
            ],
            [
                'id' => 36,
                'name' => 'Update Staff Menus',
                'route' => 'teachers.update.menu',
                'type' => 'access',
                'order' => 6,
                'parentId' => 3
            ],
            [
                'id' => 37,
                'name' => 'Update Staff Training Access',
                'route' => 'teachers.update.training.access',
                'type' => 'access',
                'order' => 7,
                'parentId' => 3
            ],
            [
                'id' => 38,
                'name' => 'View Staff Referral Details',
                'route' => 'teachers.view.referral.details',
                'type' => 'access',
                'order' => 8,
                'parentId' => 3
            ],
            [
                'id' => 39,
                'name' => 'Edit Role and status',
                'route' => 'teachers.role.status',
                'type' => 'access',
                'order' => 9,
                'parentId' => 3
            ],

            [
                'id' => 4,
                'name' => 'Company Admins',
                'route' => 'companyuser.index',
                'type' => 'menu',
                'order' => 4,
                'icon_class' => 'fa fa-solid fa-building',
                'parentId' => null
            ],
            [
                'id' => 41,
                'name' => 'Add Company Admin',
                'route' => 'companyuser.create',
                'type' => 'access',
                'order' => 1,
                'parentId' => 4
            ],
            [
                'id' => 42,
                'name' => 'View Company Admin',
                'route' => 'companyuser.edit',
                'type' => 'access',
                'order' => 2,
                'parentId' => 4
            ],
            [
                'id' => 43,
                'name' => 'Update Company Admin',
                'route' => 'companyuser.update',
                'type' => 'access',
                'order' => 3,
                'parentId' => 4
            ],
            [
                'id' => 44,
                'name' => 'Delete Company Admin',
                'route' => 'companyuser.destroy',
                'type' => 'access',
                'order' => 4,
                'parentId' => 4
            ],
            [
                'id' => 5,
                'name' => 'Trainings',
                'route' => 'training.management',
                'type' => 'menu',
                'order' => 5,
                'icon_class' => 'fas fa-chalkboard-teacher',
                'parentId' => null
            ],
            [
                'id' => 51,
                'name' => 'Add Training',
                'route' => 'programs.create',
                'type' => 'access',
                'order' => 1,
                'parentId' => 5
            ],
            [
                'id' => 6,
                'name' => 'View all Trainings',
                'route' => 'programs.index',
                'type' => 'menu',
                'parentId' => 5
            ],
            [
                'id' => 64,
                'name' => 'Email Logs',
                'route' => 'admin.email-logs.index',
                'type' => 'menu',
                'isParent' => 'no',
                'parentId' => 60
            ],
            [
                'id' => 61,
                'name' => 'Export Training details',
                'route' => 'programs.export.participants',
                'type' => 'menu',
                'parentId' => 5
            ],
            [
                'id' => 61,
                'name' => 'Grouped Trainings',
                'route' => 'groupedprogram.index',
                'type' => 'menu',
                'parentId' => 5
            ],
            [
                'id' => 7,
                'name' => 'Trashed Trainings',
                'route' => 'programs.trashed',
                'type' => 'menu',
                'parentId' => 5
            ],
            [
                'id' => 8,
                'name' => 'Coupons',
                'route' => 'coupon.index',
                'type' => 'menu',
                'order' => 6,
                'icon_class' => 'fa fa-gift',
                'parentId' => null
            ],
            [
                'id' => 81,
                'name' => 'Add Coupon',
                'route' => 'coupon.create',
                'type' => 'access',
                'order' => 1,
                'parentId' => 8
            ],
            [
                'id' => 82,
                'name' => 'View Coupon',
                'route' => 'coupon.edit',
                'type' => 'access',
                'order' => 2,
                'parentId' => 8
            ],
            [
                'id' => 83,
                'name' => 'Update Coupon',
                'route' => 'coupon.update',
                'type' => 'access',
                'order' => 3,
                'parentId' => 8
            ],
            [
                'id' => 84,
                'name' => 'View Coupon Usage',
                'route' => 'coupon.show',
                'type' => 'access',
                'order' => 4,
                'parentId' => 8
            ],
            [
                'id' => 85,
                'name' => 'Delete Coupon',
                'route' => 'coupon.destroy',
                'type' => 'access',
                'order' => 5,
                'parentId' => 8
            ],

            [
                'id' => 9,
                'name' => 'Financials',
                'route' => 'financials',
                'type' => 'menu',
                'order' => 7,
                'icon_class' => 'far fa-money-bill-alt',
                'parentId' => null
            ],
            [
                'id' => 10,
                'name' => 'Attempted Payments',
                'route' => 'pop.index',
                'type' => 'menu',
                'parentId' => 9
            ],
            [
                'id' => 11,
                'name' => 'Proof of Payment',
                'route' => 'proof.payment',
                'type' => 'menu',
                'parentId' => 9
            ],
            [
                'id' => 124,
                'name' => 'Certificate Payment Proofs',
                'route' => 'certificate.payment.proofs',
                'type' => 'menu',
                'parentId' => 9
            ],
            [
                'id' => 125,
                'name' => 'View Certificate Payment Proof',
                'route' => 'certificate.payment.proofs.file',
                'type' => 'access',
                'order' => 1,
                'parentId' => 9
            ],
            [
                'id' => 126,
                'name' => 'Review Certificate Payment Proof',
                'route' => 'certificate.payment.proofs.review',
                'type' => 'access',
                'order' => 2,
                'parentId' => 9
            ],
            [
                'id' => 111,
                'name' => 'Edit/Update Proof of Payment',
                'route' => 'pop.edit',
                'type' => 'access',
                'order' => 1,
                'parentId' => 9
            ],

            [
                'id' => 113,
                'name' => 'Approve Proof of Payment',
                'route' => 'pop.show',
                'type' => 'access',
                'order' => 3,
                'parentId' => 9
            ],
            [
                'id' => 114,
                'name' => 'Delete Proof of Payment',
                'route' => 'pop.destroy',
                'type' => 'access',
                'order' => 4,
                'parentId' => 9
            ],
            [
                'id' => 12,
                'name' => 'Transactions',
                'route' => 'payments.index',
                'type' => 'menu',
                'parentId' => 9
            ],
            [
                'id' => 121,
                'name' => 'Update Transaction',
                'route' => 'payments.edit',
                'type' => 'access',
                'order' => 1,
                'parentId' => 9
            ],
            [
                'id' => 122,
                'name' => 'Send Transaction Receipt',
                'route' => 'payments.show',
                'type' => 'access',
                'order' => 2,
                'parentId' => 9
            ],

            [
                'id' => 123,
                'name' => 'Delete Transaction',
                'route' => 'payments.destroy',
                'type' => 'access',
                'order' => 3,
                'parentId' => 9
            ],
            [
                'id' => 13,
                'name' => 'CRM Tool',
                'route' => 'complains.index',
                'type' => 'menu',
                'order' => 8,
                'icon_class' => 'far fa-comments',
                'parentId' => null
            ],
            [
                'id' => 14,
                'name' => 'LMS',
                'route' => 'lms',
                'type' => 'menu',
                'order' => 9,
                'icon_class' => 'fa fa-clipboard-list',
                'parentId' => null
            ],
            [
                'id' => 15,
                'name' => 'Materials',
                'route' => 'materials.index',
                'type' => 'menu',
                'parentId' => 14
            ],
            [
                'id' => 15,
                'name' => 'Modules',
                'route' => 'modules.index',
                'type' => 'menu',
                'parentId' => 14
            ],
            [
                'id' => 17,
                'name' => 'Pre Test results',
                'route' => 'pretest.select',
                'type' => 'menu',
                'parentId' => 14
            ],
            [
                'id' => 18,
                'name' => 'Post Test Results',
                'route' => 'posttest.results',
                'type' => 'menu',
                'parentId' => 14
            ],
            [
                'id' => 19,
                'name' => 'Certificates',
                'route' => 'certificates.index',
                'type' => 'menu',
                'parentId' => 14
            ],
            [
                'id' => 199,
                'name' => 'Certificates Templates',
                'route' => 'certificates.regeneration.templates',
                'type' => 'menu',
                'parentId' => 14
            ],
            [
                'id' => 199,
                'name' => 'Certificate Gen. Requests',
                'route' => 'certificates.regeneration.requests',
                'type' => 'menu',
                'parentId' => 14
            ],
            [
                'id' => 20,
                'name' => 'Score Settings',
                'route' => 'scoreSettings.index',
                'type' => 'menu',
                'parentId' => 14
            ],

            [
                'id' => 21,
                'name' => 'Email Participants',
                'route' => 'users.mail',
                'type' => 'menu',
                'order' => 12,
                'icon_class' => 'fa fa-envelope',
                'parentId' => null
            ],
            [
                'id' => 22,
                'name' => 'Payment modes',
                'route' => 'payment-modes.index',
                'type' => 'menu',
                'order' => 15,
                'icon_class' => 'fa fa-credit-card',
                'parentId' => null
            ],
            [
                'id' => 23,
                'name' => 'Currency Management',
                'route' => 'currency.index',
                'type' => 'menu',
                'order' => 16,
                'icon_class' => 'fa fa-money-bill-wave',
                'parentId' => null
            ],
            [
                'id' => 26,
                'name' => 'Blacklist Management',
                'route' => 'blacklist.index',
                'type' => 'menu',
                'order' => 17,
                'icon_class' => 'fa fa-ban',
                'parentId' => null
            ],
            [
                'id' => 43,
                'name' => 'General Settings',
                'route' => 'settings.index',
                'order' => 20,
                'type' => 'menu',
                'icon_class' => 'fa fa-cog',
                'parentId' => null
            ],
            [
                'id' => 53,
                'name' => 'Certificate Verification Logs',
                'route' => 'certificate.verification.logs',
                'type' => 'menu',
                'order' => 10,
                'icon_class' => 'fas fa-shield-alt',
                'parentId' => null
            ],
            [
                'id' => 56,
                'name' => 'WAACSP Applications',
                'route' => 'admin.waacsp-applications.index',
                'type' => 'menu',
                'order' => 10.5,
                'icon_class' => 'fas fa-id-card',
                'parentId' => null
            ],
            [
                'id' => 54,
                'name' => 'Truncate Verification Logs',
                'route' => 'truncate.verification.log',
                'type' => 'access',
                'order' => 1,
                'parentId' => 53
            ],
            [
                'id' => 55,
                'name' => 'Certificate Designer',
                'route' => 'certificates.manage.templates.index',
                'type' => 'menu',
                'order' => 11,
                'icon_class' => 'fa fa-file-text',
                'parentId' => null
            ],
            [
                'id' => 60,
                'name' => 'System Logs',
                'type' => 'menu',
                'route' => '',
                'isParent' => 'yes',
                'parentId' => null,
                'icon_class' => 'fa fa-exclamation-circle',
            ],
            [
                'id' => 61,
                'name' => 'Error Logs',
                'route' => 'admin.errors.index',
                'type' => 'menu',
                'isParent' => 'no',
                'parentId' => 60

            ],
            [
                'id' => 62,
                'name' => 'Error Files',
                'route' => 'admin.error-files.index',
                'type' => 'menu',
                'isParent' => 'no',
                'parentId' => 60
            ],
            [
                'id' => 63,
                'name' => 'Cron Tasks',
                'route' => 'admin.utility-cron-tasks.index',
                'type' => 'menu',
                'isParent' => 'no',
                'parentId' => 60
            ],
        ],
    'training_permissions' => [
            [
                'id' => 1,
                'name' => 'Training CRUD',
                'order' => 1,
            ],
            [
                'id' => 2,
                'name' => 'Modules CRUD',
                'order' => 3,
            ],
            [
                'id' => 8,
                'name' => 'Materials CRUD',
                'order' => 2,
            ],
            [
                'id' => 3,
                'name' => 'Questions CRUD',
                'order' => 3,
            ],

            [
                'id' => 4,
                'name' => 'Certificate Actions',
                'order' => 4,
            ],
            [
                'id' => 5,
                'name' => 'Tests Actions',
                'order' => 5,
            ],
            [
                'id' => 7,
                'name' => 'Score Settings Actions',
                'order' => 7,
            ],

            // Children
            [
                'id' => 1,
                'name' => 'Export Participant\'s details',
                'route' => 'program.detailsexport',
                'order' => 1,
                'category_id' => 1
            ],
            [
                'id' => 2,
                'name' => 'Edit Training',
                'route' => 'programs.edit',
                'order' => 1,
                'category_id' => 1
            ],
            [
                'id' => 3,
                'name' => 'Disable CRM',
                'route' => 'crm.hide',
                'order' => 3,
                'category_id' => 1
            ],
            [
                'id' => 4,
                'name' => 'Enable CRM',
                'route' => 'crm.show',
                'order' => 4,
                'category_id' => 1
            ],
            [
                'id' => 5,
                'name' => 'Disable Result',
                'route' => 'results.disable',
                'order' => 5,
                'category_id' => 1
            ],
            [
                'id' => 6,
                'name' => 'Enable Result',
                'route' => 'results.enable',
                'order' => 6,
                'category_id' => 1
            ],
            [
                'id' => 51,
                'name' => 'Disable Certificate',
                'route' => 'certificates.disable',
                'order' => 5,
                'category_id' => 1
            ],
            [
                'id' => 61,
                'name' => 'Enable Certificate',
                'route' => 'certificates.enable',
                'order' => 6,
                'category_id' => 1
            ],
            [
                'id' => 7,
                'name' => 'Reset Password',
                'route' => 'password.reset',
                'order' => 7,
                'category_id' => 1
            ],
            [
                'id' => 8,
                'name' => 'Close Registration',
                'route' => 'registration.close',
                'order' => 8,
                'category_id' => 1
            ],
            [
                'id' => 9,
                'name' => 'Extend Registration',
                'route' => 'registration.open',
                'order' => 9,
                'category_id' => 1
            ],
            [
                'id' => 10,
                'name' => 'Open Earlybird',
                'route' => 'earlybird.open',
                'order' => 10,
                'category_id' => 1
            ],
            [
                'id' => 11,
                'name' => 'Close Earlybird',
                'route' => 'earlybird.close',
                'order' => 11,
                'category_id' => 1
            ],
            [
                'id' => 12,
                'name' => 'Clone Training',
                'route' => 'training.clone',
                'order' => 12,
                'category_id' => 1
            ],
            [
                'id' => 13,
                'name' => 'Bulk Import',
                'route' => 'training.import',
                'order' => 13,
                'category_id' => 1
            ],
            [
                'id' => 14,
                'name' => 'Trash Training',
                'route' => 'programs.destroy',
                'order' => 14,
                'category_id' => 1
            ],
            [
                'id' => 15,
                'name' => 'View Modules',
                'route' => 'modules.index',
                'order' => 15,
                'category_id' => 2
            ],
            [
                'id' => 15,
                'name' => 'Add Modules',
                'route' => 'modules.create',
                'order' => 15,
                'category_id' => 2
            ],
            [
                'id' => 16,
                'name' => 'Edit Modules',
                'route' => 'modules.edit',
                'order' => 16,
                'category_id' => 2
            ],
            [
                'id' => 17,
                'name' => 'Update Modules',
                'route' => 'modules.update',
                'order' => 17,
                'category_id' => 2
            ],
            [
                'id' => 18,
                'name' => 'Clone Modules',
                'route' => 'modules.show',
                'order' => 18,
                'category_id' => 2
            ],
            [
                'id' => 18,
                'name' => 'Enable Modules',
                'route' => 'modules.enable',
                'order' => 18,
                'category_id' => 2
            ],
            [
                'id' => 18,
                'name' => 'Disable Modules',
                'route' => 'modules.disable',
                'order' => 18,
                'category_id' => 2
            ],
            [
                'id' => 19,
                'name' => 'Delete Modules',
                'route' => 'modules.destroy',
                'order' => 18,
                'category_id' => 2
            ],
            [
                'id' => 80,
                'name' => 'View Materials',
                'route' => 'material.program.select',
                'order' => 1,
                'category_id' => 8
            ],
            [
                'id' => 81,
                'name' => 'Add Materials',
                'route' => 'materials.store',
                'order' => 2,
                'category_id' => 8
            ],
            [
                'id' => 22,
                'name' => 'Download Materials',
                'route' => 'getmaterial',
                'order' => 3,
                'category_id' => 8
            ],
            [
                'id' => 23,
                'name' => 'Clone Materials',
                'route' => 'material.clone',
                'order' => 4,
                'category_id' => 8
            ],
            [
                'id' => 23,
                'name' => 'Delete Materials',
                'route' => 'materials.destroy',
                'order' => 5,
                'category_id' => 8
            ],
            [
                'id' => 25,
                'name' => 'Perform Certificate Actions',
                'route' => 'certificate-actions',
                'order' => 25,
                'category_id' => 4
            ],
            [
                'id' => 26,
                'name' => 'Download Certificate',
                'route' => '',
                'order' => 26,
                'category_id' => 4
            ],
            [
                'id' => 27,
                'name' => 'Delete Certificate',
                'route' => 'certificates.destroy',
                'order' => 27,
                'category_id' => 4
            ],
            [
                'id' => 28,
                'name' => 'Add New Score Setting',
                'route' => 'scoreSettings.create',
                'order' => 28,
                'category_id' => 7
            ],
            [
                'id' => 29,
                'name' => 'Edit Score Setting',
                'route' => 'scoreSettings.edit',
                'order' => 29,
                'category_id' => 7
            ],
            [
                'id' => 29,
                'name' => 'Update Score Setting',
                'route' => 'scoreSettings.update',
                'order' => 29,
                'category_id' => 7
            ],
            [
                'id' => 30,
                'name' => 'Delete Score Setting',
                'route' => 'scoreSettings.destroy',
                'order' => 30,
                'category_id' => 7
            ],
            [
                'id' => 30,
                'name' => 'View Test Results',
                'route' => 'view.tests',
                'order' => 30,
                'category_id' => 5
            ],
            [
                'id' => 31,
                'name' => 'Export Test Results',
                'route' => 'result.export',
                'order' => 31,
                'category_id' => 5
            ],
            [
                'id' => 32,
                'name' => 'View Certification Score',
                'route' => 'view-certification-score',
                'order' => 32,
                'category_id' => 5
            ],
            [
                'id' => 33,
                'name' => 'View Roleplay Score',
                'route' => 'view-roleplay-score',
                'order' => 33,
                'category_id' => 5
            ],
            [
                'id' => 34,
                'name' => 'View Email Score',
                'route' => 'view-email-score',
                'order' => 34,
                'category_id' => 5
            ],
            [
                'id' => 35,
                'name' => 'View CRM Score',
                'route' => 'view-crm-score',
                'order' => 35,
                'category_id' => 5
            ],
            [
                'id' => 36,
                'name' => 'View Class Tests Score',
                'route' => 'view-class-score',
                'order' => 36,
                'category_id' => 5
            ],
            [
                'id' => 36,
                'name' => 'View Total Scores',
                'route' => 'view-total-score',
                'order' => 36,
                'category_id' => 5
            ],

            [
                'id' => 37,
                'name' => 'Update Certification Score',
                'route' => 'update-certification-score',
                'order' => 37,
                'category_id' => 5
            ],
            [
                'id' => 38,
                'name' => 'Update Roleplay Score',
                'route' => 'update-roleplay-score',
                'order' => 38,
                'category_id' => 5
            ],
            [
                'id' => 39,
                'name' => 'Update Email Score',
                'route' => 'update-email-score',
                'order' => 39,
                'category_id' => 5
            ],
            [
                'id' => 40,
                'name' => 'Update CRM Score',
                'route' => 'update-crm-score',
                'order' => 40,
                'category_id' => 5
            ],
            [
                'id' => 41,
                'name' => 'View Single Post Test Result',
                'route' => 'results.add',
                'order' => 41,
                'category_id' => 5
            ],
            [
                'id' => 41,
                'name' => 'Add/Update Grader\'s Comment',
                'route' => 'results.grader',
                'order' => 41,
                'category_id' => 5
            ],
            [
                'id' => 41,
                'name' => 'Add/Update Facilitator\'s Comment',
                'route' => 'results.facilitator',
                'order' => 41,
                'category_id' => 5
            ],
            [
                'id' => 41,
                'name' => 'Enable Post Test Resit',
                'route' => 'results.destroy',
                'order' => 41,
                'category_id' => 5
            ],

            [
                'id' => 42,
                'name' => 'Stop Resit Process',
                'route' => 'stopredotest',
                'order' => 42,
                'category_id' => 5
            ],
            [
                'id' => 41,
                'name' => 'View Single Pre Test Result',
                'route' => 'mocks.add',
                'order' => 41,
                'category_id' => 5
            ],

        ],
];
