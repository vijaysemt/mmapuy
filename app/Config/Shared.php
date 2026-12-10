<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Access rules of the modules that several user types share (SharedController).
 *
 * One entry per module in $modules. Every module has its own:
 *   profiles      what a kind of user may see in this module
 *   roleProfiles  role id => profile name   (roles that are not listed cannot open the module)
 *
 * Profile keys (used by the module itself, so each module can define what it needs):
 *   scope          filter => key of the value in the session (looked up in session('userdata') first, then in the
 *                  session itself). If a value is missing the module is refused, it never runs unrestricted.
 *                  The scope is read from the SESSION only, never from the URL.
 *   reports        (docs_requests) which reports the user may open: district, department, bank
 *   forwardedOnly  (family_search) true = only applications forwarded to a bank
 *   actions        (family_search) name of a file in app/Views/pages/shared/family_search/actions/<name>.php that
 *                  draws the buttons of the "Action" column, or null = no Action column
 *
 * To add a module: add an entry here, a method + section in SharedController and SharedModel,
 * a view folder pages/shared/<module>/ and a route shared/<module>.
 */
class Shared extends BaseConfig
{
    /** @var array<string,array{profiles:array<string,array<string,mixed>>,roleProfiles:array<string,string>}> */
    public array $modules = [

        // ---------------------------------------------------------------- family search
        'family_search' => [

            'profiles' => [
                'super_admin' => ['scope' => [],                                       'forwardedOnly' => true,  'actions' => null],
                'slbc'        => ['scope' => [],                                       'forwardedOnly' => true,  'actions' => null],
                'branch'      => ['scope' => ['branch_id' => 'branch_id'],             'forwardedOnly' => true,  'actions' => null],
                'district'    => ['scope' => ['district_id' => 'district_id'],         'forwardedOnly' => false, 'actions' => null],
                'adc'         => ['scope' => ['district_id' => 'district_id'],         'forwardedOnly' => false, 'actions' => null],
                'department'  => ['scope' => ['department_id' => 'department_id'],     'forwardedOnly' => false, 'actions' => null],
                'department_district' => [
                    'scope'         => ['district_id' => 'district_id', 'department_id' => 'department_id'],
                    'forwardedOnly' => false,
                    'actions'       => null,
                ],
            ],

            /**
             * !! Fill in your real role ids, for example:
             *        '6'  => 'super_admin',
             *        '11' => 'slbc',
             *        '7'  => 'branch',
             *        '2'  => 'district',
             *        '3'  => 'department',
             */
             'roleProfiles' => [
                '9' => 'super_admin',
                '12' => 'branch',
                '4' => 'slbc',
            ],
        ],

        // ---------------------------------------------------------------- docs requests count
        // reports: which of district / department / bank wise reports the user may open
        // scope:   district_id (ms.district_id) and / or bank_id (ms.forwarded_to_bank), value from the session
        'docs_requests' => [

            'profiles' => [
                'super_admin' => ['scope' => [],                                               'reports' => ['district', 'department', 'bank']],
                'slbc'        => ['scope' => [],                                               'reports' => ['bank', 'district']],
                'adc'         => ['scope' => ['district_id' => 'district_id'],                 'reports' => ['department']],
                'bank'        => ['scope' => ['bank_id' => 'bank_id'],                         'reports' => ['department', 'district']],
                'ldm'         => ['scope' => ['district_id' => 'ldm_user_district_id'],        'reports' => ['bank']],
            ],

            /**
             * !! Fill in your real role ids, for example:
             *        '6' => 'super_admin', '11' => 'slbc', '8' => 'adc', '9' => 'bank', '10' => 'ldm',
             */
           'roleProfiles' => [
                '9' => 'super_admin',
                '4' => 'slbc',
                '8' => 'ADC',
                '11' => 'LDM',
                '13' => 'bank',
            ],
        ],

         'bank_documents' => [

            'profiles' => [
                'super_admin' => [
                    'scope'       => [],
                    'departments' => null,
                    'excludeSsa'  => false,
                    'statusTypes' => ['1', '2', '3', '4', '5'],
                    'documents'   => ['saral_approved_doc', 'physical_docs', 'health_insurance_doc', 'rejection_docs'],
                    'actions'     => null,
                ],
                'slbc' => [
                    'scope'       => [],
                    'departments' => ['2', '5', '11', '18'],
                    'excludeSsa'  => true,
                    'statusTypes' => ['1', '2', '3', '4'],
                    'documents'   => ['saral_approved_doc', 'physical_docs', 'health_insurance_doc'],
                    'actions'     => null,
                ],
            ],

            /** !! Fill in your real role ids, for example:  '6' => 'super_admin', '11' => 'slbc' */
            'roleProfiles' => [
                '9' => 'super_admin',
                '4' => 'slbc'
            ],
        ],

        // ---------------------------------------------------------------- next shared module goes here
    ];
}