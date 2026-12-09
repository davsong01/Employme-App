<?php

return [
    'menus' => [
            // Categories
            [
                'id' => 1,
                'name' => 'Organization Dashboard',
                'route' => 'dashboard',
                'isParent' => 'yes',
            ],
            [
                'id' => 2,
                'name' => 'Participant Management',
                'route' => 'users.index',
                'isParent' => 'yes',
            ],

            [
                'id' => 3,
                'name' => 'LMS',
                'route' => '',
                'isParent' => 'yes',
            ],
            [
                'id' => 4,
                'name' => 'Pre Test Results',
                'route' => 'pretest.select',
                'isParent' => 'no',
                'parentId' => 3

            ],
            [
                'id' => 5,
                'name' => 'Post Tests Results',
                'route' => 'posttest.results',
                'isParent' => 'no',
                'parentId' => 3
            ],
            [
                'id' => 6,
                'name' => 'CRM Tool',
                'route' => 'complains.index',
                'isParent' => 'yes',
            ],
        ],
];
