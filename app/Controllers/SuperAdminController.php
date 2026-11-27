<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Models\CommonModel;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\SuperAdminModel;
use CodeIgniter\HTTP\RedirectResponse;

class SuperAdminController extends BaseController
{

    protected SuperAdminModel $dashboardModel;
    private const GROUPS = [
        'overview',
        'highlights',
        'families',
        'members',
        'adc',
        'mela',
        'applications',
        'reported',
    ];

    /** Old CI3 $this->all_versions. Change if your value is different. */
    private const ALL_VERSIONS = '1,2';

    /** Cache lifetime in seconds. Use ?refresh=1 to bypass. */
    private const CACHE_TTL = 300;

    /** Pages these report links point to (convert / adjust to your CI4 routes). */
    private const LINKS = [
        'district_family' => 'super-admin/district-dashboard',
        'district_member' => 'super-admin/district-dashboard',
        'pending'         => 'super-admin/view-count-list',
    ];

    public function __construct()
    {
        $this->dashboardModel = new SuperAdminModel();
    }
    public function index()
    {
        $session = session();

        // Authentication check
        if (!$session->get('isLoggedIn')) {
            return redirect()->to(site_url('login'));
        }

        $role = (string) $session->get('roleid');

        $roles = config('AuthRoles');

        $headerOnly = in_array(
            $role,
            $roles->headerOnlyRoles,
            true
        );

        $version = (string) $this->request->getGet('v');

        // Default dashboard version
        if (!in_array($version, ['1', '2'], true)) {
            $version = '2';
        }

        $data = [
            'role'           => (string) $session->get('roleid'),
            'user'           => $session->get('userdata') ?? [],
            'headerOnly'     => $headerOnly,
            'dashboardTitle' => 'Super Admin Dashboard',
            'dashboardVersion' => $version,
            'statsApiUrl'    => site_url('api/super-admin/dashboard-stats'),
        ];

        return view('pages/super_admin/dashboard_md', $data);
    }



    public function stats()
    {
        $session = session();

        if (!$session->get('isLoggedIn')) {
            return $this->response->setStatusCode(401)->setJSON([
                'status'  => false,
                'message' => 'Session expired. Please login again.',
            ]);
        }

        // Release the session lock so parallel tab requests are not queued
        session_write_close();

        $version = (string) $this->request->getGet('v');
        $group   = (string) $this->request->getGet('group');
        $refresh = $this->request->getGet('refresh') === '1';

        if (!in_array($version, ['1', '2'], true) || !in_array($group, self::GROUPS, true)) {
            return $this->response->setStatusCode(400)->setJSON([
                'status'  => false,
                'message' => 'Invalid version or group.',
            ]);
        }

        try {
            $cache    = cache();
            $cacheKey = "sa_dash_v{$version}_{$group}";
            $data     = $refresh ? null : $cache->get($cacheKey);
            $fromCache = $data !== null;

            if ($data === null) {
                $data = $this->dashboardModel->getGroupStats($group, $version);
                $cache->save($cacheKey, $data, 600); // 10 minutes
            }

            return $this->response->setJSON([
                'status'  => true,
                'cached'  => $fromCache,
                'data'    => $data,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Super Admin Dashboard API Error: ' . $e->getMessage());

            return $this->response->setStatusCode(500)->setJSON([
                'status'  => false,
                'message' => 'Unable to load dashboard statistics.',
            ]);
        }
    }


    /**
     * ADD TO: app/Controllers/SuperAdminController.php
     *
     * 1. Add these two lines under the existing `use` statements:
     *        use App\Models\CommonModel;
     *        use CodeIgniter\HTTP\RedirectResponse;
     *
     * 2. Paste everything below inside the class, before the last closing brace.
     *    It uses the existing $this->dashboardModel (SuperAdminModel).
     *
     * Replaces the separate DistrictReportController.
     */



    public function districtReportDashboard(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $v = trim((string) $this->request->getGet('v'));

        return view('pages/super_admin/district_report_dashboard', $this->reportBaseData() + [
            'version' => preg_match('/^[12](,[12])?$/', $v) === 1 ? $v : '1',
        ]);
    }

    public function districtReportFamilyWise(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $version = $this->resolveReportVersion();
        $key     = 'rep_family_' . str_replace(',', '_', $version);

        $rows = $this->cachedReport($key, fn(): array => $this->dashboardModel->getFamilyWise($version));

        // Old behaviour: mela_phase=6 shows only district 08 (the Total row stays).
        if ((string) $this->request->getGet('mela_phase') === '6') {
            $rows = array_values(array_filter(
                $rows,
                static fn(array $r): bool => in_array((string) $r['id'], ['08', ''], true)
            ));
        }

        return view('pages/super_admin/district_report_family_wise', $this->reportBaseData() + [
            'rows'    => $rows,
            'version' => $version,
            'urls'    => $this->reportLinks(),
        ]);
    }

    public function districtReportMemberWise(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $version  = $this->resolveReportVersion();
        $selected = (string) $this->request->getGet('mela_phase');

        $common = new CommonModel();
        $phase  = $common->parseMelaPhaseSelection($selected);

        $key = sprintf(
            'rep_member_%s_%d_%d',
            str_replace(',', '_', $version),
            $phase['mela_phase'],
            $phase['is_ssa']
        );

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getMemberWise(
                $version,
                $phase['mela_phase'],
                $phase['is_ssa']
            )
        );

        return view('pages/super_admin/district_report_member_wise', $this->reportBaseData() + [
            'rows'                => $rows,
            'version'             => $version,
            'selected_version'    => $this->request->getGet('v') ?? '',
            'selected_mela_phase' => $selected,
            'mela_phases'         => $common->getMelaPhases($version),
            'urls'                => $this->reportLinks(),
        ]);
    }

    // ------------------------------------------------------------------

    /** Same session check as SuperAdminController. */
    private function reportGuard(): ?RedirectResponse
    {
        if (! session()->get('isLoggedIn')) {
            return redirect()->to(site_url('login'));
        }

        // Reports can be slow: release the session lock so other tabs are not blocked.
        session_write_close();

        return null;
    }

    /** Data needed by layouts/dashboard (header + footer). */
    private function reportBaseData(): array
    {
        $session = session();
        $role    = (string) $session->get('roleid');

        return [
            'role'       => $role,
            'user'       => $session->get('userdata') ?? [],
            'headerOnly' => in_array($role, config('AuthRoles')->headerOnlyRoles, true),
        ];
    }

    /** "1", "2" or "1,2". Empty / "0" / invalid => all versions (old behaviour). */
    private function resolveReportVersion(): string
    {
        $v = trim((string) $this->request->getGet('v'));

        if ($v === '' || $v === '0') {
            return self::ALL_VERSIONS;
        }

        return preg_match('/^[12](,[12])?$/', $v) === 1 ? $v : self::ALL_VERSIONS;
    }

    private function cachedReport(string $key, \Closure $callback): array
    {
        $cache = cache();

        if ($this->request->getGet('refresh') === '1') {
            $cache->delete($key);
        }

        return $cache->remember($key, self::CACHE_TTL, $callback);
    }

    /** @return array<string,string> */
    private function reportLinks(): array
    {
        return array_map(static fn(string $path): string => site_url($path), self::LINKS);
    }



    public function departmentWiseReport(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $version  = $this->resolveReportVersion();
        $selected = (string) $this->request->getGet('mela_phase');

        $common = new CommonModel();
        $phase  = $common->parseMelaPhaseSelection($selected);

        $key = sprintf(
            'rep_dept_%s_%d_%d',
            str_replace(',', '_', $version),
            $phase['mela_phase'],
            $phase['is_ssa']
        );

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getDepartmentWise(
                $version,
                $phase['mela_phase'],
                $phase['is_ssa']
            )
        );

        return view('pages/super_admin/department_wise_report', $this->reportBaseData() + [
            'rows'                => $rows,
            'version'             => $version,
            'selected_version'    => $this->request->getGet('v') ?? '',
            'selected_mela_phase' => $selected,
            'mela_phases'         => $common->getMelaPhases($version),
        ]);
    }


    public function bankDashboard(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $v = trim((string) $this->request->getGet('v'));

        return view('pages/super_admin/bank_dashboard', $this->reportBaseData() + [
            'version' => preg_match('/^[12](,[12])?$/', $v) === 1 ? $v : '1',
        ]);
    }

    public function bankWiseReport(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $version    = $this->resolveReportVersion();
        $districtId = $this->resolveDistrictParam('');          // default: all districts
        $selected   = (string) $this->request->getGet('mela_phase');

        $common = new CommonModel();
        $phase  = $common->parseMelaPhaseSelection($selected);

        $key = sprintf(
            'rep_bank_%s_%s_%d_%d',
            str_replace(',', '_', $version),
            $districtId === '' ? 'all' : $districtId,
            $phase['mela_phase'],
            $phase['is_ssa']
        );

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getAplicationsCountBankWise(
                $version,
                $districtId,
                $phase['mela_phase'],
                $phase['is_ssa']
            )
        );

        return view('pages/super_admin/bank_wise_report', $this->reportBaseData() + [
            'rows'                => $rows,
            'version'             => $version,
            'district_list'       => $this->dashboardModel->getDistrictOptions(),
            'selected_district'   => (string) $this->request->getGet('d'),
            'selected_version'    => $this->request->getGet('v') ?? '',
            'selected_mela_phase' => $selected,
            'mela_phases'         => $common->getMelaPhases($version),
        ]);
    }

    public function branchWiseReport(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $version    = $this->resolveReportVersion();
        $districtId = $this->resolveDistrictParam('01');        // old default district is 01
        $selected   = (string) $this->request->getGet('mela_phase');

        $common = new CommonModel();
        $phase  = $common->parseMelaPhaseSelection($selected);

        $key = sprintf(
            'rep_branch_%s_%s_%d_%d',
            str_replace(',', '_', $version),
            $districtId === '' ? 'all' : $districtId,
            $phase['mela_phase'],
            $phase['is_ssa']
        );

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getAplicationsCountBranchWise(
                $version,
                $districtId,
                $phase['mela_phase'],
                $phase['is_ssa']
            )
        );

        return view('pages/super_admin/branch_wise_report', $this->reportBaseData() + [
            'rows'                => $rows,
            'version'             => $version,
            'district_list'       => $this->dashboardModel->getDistrictOptions(),
            'selected_district'   => (string) $this->request->getGet('d'),
            'selected_version'    => $this->request->getGet('v') ?? '',
            'selected_mela_phase' => $selected,
            'mela_phases'         => $common->getMelaPhases($version),
        ]);
    }

    /**
     * ?d=all  => '' (all districts); ?d=01 => '01'; missing / invalid => $default.
     */
    private function resolveDistrictParam(string $default): string
    {
        $d = trim((string) $this->request->getGet('d'));

        if ($d === 'all') {
            return '';
        }

        if ($d === '' || $d === '0') {
            return $default;
        }

        return preg_match('/^[A-Za-z0-9_-]{1,10}$/', $d) === 1 ? $d : $default;
    }



    private const SCHEME_TYPES = [
        1 => ['LOAN BASED SCHEMES',                  'ऋण आधारित योजनाएँ',              'bi-cash-coin',        'warning'],
        2 => ['SKILL DEVELOPMENT BASED SCHEMES',     'कौशल विकास आधारित योजनाएँ',       'bi-mortarboard',      'info'],
        3 => ['TRAINING CUM LOAN BASED SCHEMES',     'प्रशिक्षण सह ऋण आधारित योजनाएँ',  'bi-journal-check',    'primary'],
        4 => ['EMPLOYMENT BASED SCHEMES',            'रोजगार आधारित योजनाएँ',           'bi-briefcase',        'success'],
        5 => ['WAGE EMPLOYMENT BASED SCHEMES',       'वेतन रोज़गार आधारित योजनाएँ',      'bi-wallet2',          'info'],
        6 => ['Establishment based scheme',          'स्थापना आधारित योजना',            'bi-shop',             'danger'],
    ];

    /** Opened from the "Schemewise Reports" card on the dashboard. */
    public function schemeReportDashboard(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $v = trim((string) $this->request->getGet('v'));

        return view('pages/super_admin/scheme_type_dashboard', $this->reportBaseData() + [
            'version' => preg_match('/^[12](,[12])?$/', $v) === 1 ? $v : '1',
            'types'   => self::SCHEME_TYPES,
        ]);
    }

    public function schemeWiseReport(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $version = $this->resolveReportVersion();
        $type    = (int) $this->request->getGet('type');

        if (! isset(self::SCHEME_TYPES[$type])) {
            return redirect()->to(site_url('super-admin/scheme-report-dashboard?v=' . $version));
        }

        $key = sprintf('rep_scheme_%s_%d', str_replace(',', '_', $version), $type);

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getSchemeDepartmentWiseReport(
                $this->dashboardModel->getSchemeIdsByType($type),
                $version
            )
        );

        return view('pages/super_admin/scheme_wise_report', $this->reportBaseData() + [
            'rows'    => $rows,
            'version' => $version,
            'type'    => $type,
            'title'   => self::SCHEME_TYPES[$type],
        ]);
    }


    /** Rows per page on the application list. */
    private const LIST_PER_PAGE = 500;

    /** Old "type" numbers of view_count_list -> report column. */
    private const LEGACY_PENDING_TYPES = [
        1 => 'apporved_no_action',            // pending at department
        2 => 'forwarded_to_bank_no_action',   // pending at bank
        3 => 'pending_disbursal',             // pending for disbursal
    ];

    /** Heading of the application list for every clickable count of the member wise report. */
    private const METRIC_LABELS = [
        'FamilySurveyed'              => 'Total families surveyed (attended mela)',
        'MembersSurveyed'             => 'Total members surveyed (attended mela)',
        'ApplicationsReceived'        => 'Total members forwarded to department',
        'Applicationsunattended'      => 'Applications unattended',
        'ApplicationsInprogress'      => 'Applications in-progress',
        'ApplicationsSanction'        => 'Applications approved',
        'noscheme'                    => 'Members opted for no scheme',
        'LoanApplication'             => 'Loan sanctioned',
        'LoanDisbursed'               => 'Loan disbursed',
        'LoanApplicationByDept'       => 'Self-Employment / loan sanctioned by department',
        'LoanDisbursedByDept'         => 'Loan disbursed by department',
        'Rejected_by_dept'            => 'Applications rejected by department',
        'not_interested_by_dept'      => 'Applicant not interested',
        'apporved_no_action'          => 'Pending at department (no action after approval)',
        'wage_emp'                    => 'Wage employment given',
        'training_given'              => 'Training given',
        'honorarium_given'            => 'Honorarium given',
        'forwarded_to_bank'           => 'Applications forwarded to bank',
        'forwarded_to_bank_no_action' => 'Pending at bank (no action taken)',
        'pending_disbursal'           => 'Pending for disbursal',
        'recjeted_by_bank'            => 'Applications rejected by bank',
    ];

    /** A safe id from the query string (district / department codes like "02"), or ''. */
    private function resolveIdParam(string $name): string
    {
        $value = trim((string) $this->request->getGet($name));

        return preg_match('/^[A-Za-z0-9_-]{1,10}$/', $value) === 1 ? $value : '';
    }

    /** 1 = family wise, 2 = member wise */
    private function resolveFType(): int
    {
        return (int) $this->request->getGet('f_type') === 2 ? 2 : 1;
    }

// ----------------------------------------------------------------------

    /** Opened by clicking a district name in the family wise or member wise report. */
    public function districtDashboard(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $districtId = $this->resolveIdParam('dcode');
        $fType      = $this->resolveFType();
        $version    = $this->resolveReportVersion();

        $name = $districtId !== '' ? $this->dashboardModel->getDistrictName($districtId) : null;

        if ($name === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $key = sprintf('rep_distdash_%s_%d_%s', $districtId, $fType, str_replace(',', '_', $version));

        $stats = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getDistrictDashboard($districtId, $fType, $version)
        );

        return view('pages/super_admin/district_dashboard', $this->reportBaseData() + [
            'district_id'   => $districtId,
            'district_name' => $name,
            'f_type'        => $fType,
            'version'       => $version,
            'stats'         => $stats,
        ]);
    }

    /** Family wise: detailed department table. Member wise: department / count list. */
    public function districtDepartmentList(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $districtId = $this->resolveIdParam('dcode');
        $fType      = $this->resolveFType();
        $version    = $this->resolveReportVersion();

        $name = $districtId !== '' ? $this->dashboardModel->getDistrictName($districtId) : null;

        if ($name === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $key = sprintf('rep_distdept_%s_%d_%s', $districtId, $fType, str_replace(',', '_', $version));

        $rows = $this->cachedReport(
            $key,
            fn(): array => $fType === 1
                ? $this->dashboardModel->getDistrictDepartmentReport($districtId)
                : $this->dashboardModel->getDistrictDepartmentCounts($districtId, $version)
        );

        return view('pages/super_admin/district_department_list', $this->reportBaseData() + [
            'district_id'   => $districtId,
            'district_name' => $name,
            'f_type'        => $fType,
            'version'       => $version,
            'rows'          => $rows,
            'pending_url'   => site_url('super-admin/view-count-list'),
        ]);
    }

    public function districtSchemeList(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $districtId = $this->resolveIdParam('dcode');
        $fType      = $this->resolveFType();
        $version    = $this->resolveReportVersion();

        $name = $districtId !== '' ? $this->dashboardModel->getDistrictName($districtId) : null;

        if ($name === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $key = sprintf('rep_distscheme_%s_%s', $districtId, str_replace(',', '_', $version));

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getDistrictSchemeCounts($districtId, $version)
        );

        return view('pages/super_admin/district_scheme_list', $this->reportBaseData() + [
            'district_id'   => $districtId,
            'district_name' => $name,
            'f_type'        => $fType,
            'version'       => $version,
            'rows'          => $rows,
        ]);
    }

    public function districtRejectedList(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $districtId = $this->resolveIdParam('dcode');
        $fType      = $this->resolveFType();
        $version    = $this->resolveReportVersion();

        $name = $districtId !== '' ? $this->dashboardModel->getDistrictName($districtId) : null;

        if ($name === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $key = sprintf('rep_distrej_%s_%s', $districtId, str_replace(',', '_', $version));

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getDistrictRejectedBySchemeDepartment($districtId, $version)
        );

        return view('pages/super_admin/district_rejected_list', $this->reportBaseData() + [
            'district_id'   => $districtId,
            'district_name' => $name,
            'f_type'        => $fType,
            'version'       => $version,
            'rows'          => $rows,
        ]);
    }

    /**
     * People behind a count.
     *
     *   ?dist_id=02&type=1&f_type=1&v=2                    old links (type 1, 2, 3)
     *   ?dist_id=02&metric=LoanDisbursed&f_type=2&v=2      every count of the member wise report
     *   optional: de=<department id>, mela_phase=6 or 6_ssa, page=2
     *
     * An empty dist_id means all districts.
     */
// public function viewCountList(): string|RedirectResponse
// {
//     if ($redirect = $this->reportGuard()) {
//         return $redirect;
//     }

//     $districtId   = $this->resolveIdParam('dist_id');
//     $departmentId = $this->resolveIdParam('de');
//     $fType        = $this->resolveFType();
//     $version      = $this->resolveReportVersion();
//     $selected     = (string) $this->request->getGet('mela_phase');

//     $metric = (string) $this->request->getGet('metric');

//     if ($metric === '') {
//         $metric = self::LEGACY_PENDING_TYPES[(int) $this->request->getGet('type')] ?? '';
//     }

//     if (! isset(self::METRIC_LABELS[$metric])) {
//         throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
//     }

//     $phase   = (new CommonModel())->parseMelaPhaseSelection($selected);
//     $page    = max(1, (int) $this->request->getGet('page'));
//     $perPage = self::LIST_PER_PAGE;

//     $result = $this->dashboardModel->getApplicationList(
//         $districtId,
//         $departmentId,
//         $metric,
//         $fType,
//         $version,
//         $phase['mela_phase'],
//         $phase['is_ssa'],
//         $page,
//         $perPage
//     );

//     $query = $this->request->getGet() ?? [];
//     unset($query['page']);

//     return view('pages/super_admin/view_count_list', $this->reportBaseData() + [
//         'district_name' => $districtId !== '' ? ($this->dashboardModel->getDistrictName($districtId) ?? '') : '',
//         'label'         => self::METRIC_LABELS[$metric],
//         'f_type'        => $fType,
//         'version'       => $version,
//         'rows'          => $result['rows'],
//         'total'         => $result['total'],
//         'page'          => $page,
//         'per_page'      => $perPage,
//         'pages'         => max(1, (int) ceil($result['total'] / $perPage)),
//         'query'         => $query,
//     ]);
// }



    /** Heading of the count list for every clickable count of the department wise report (src=dept). */
    private const DEPARTMENT_METRIC_LABELS = [
        'applicationreceived'            => 'Forwarded to department',
        'UnattendedAppli'                => 'Unattended',
        'applicationinprogress'          => 'In progress',
        'applicationinrejected'          => 'Rejected by the department',
        'ApplicationsSanction'           => 'Approved',
        'ApplicationsSanction_no_action' => 'No action after approval',
        'applicationinnotinterested'     => 'Applicant not interested',
        'employmentapplication'          => 'Wage employment',
        'trainingapplication'            => 'Training',
        'honorariumGivenList'            => 'Honorarium',
        'LoanApplicationByDept'          => 'Self-Employment / loan sanctioned by department',
        'LoanDisbursedByDept'            => 'Loan disbursed by department',
        'fwdbank'                        => 'Forwarded to bank',
        'fwdbank_no_action'              => 'No action taken by bank',
        'loanapplication'                => 'Loan sanctioned',
        'pending_disbursal'              => 'Pending for disbursal',
        'LoanDisbursed'                  => 'Loan disbursed',
        'applicationinrejectedbybank'    => 'Rejected by bank',
    ];

// ----------------------------------------------------------------------
// Department dashboard
// ----------------------------------------------------------------------

    /** Opened by clicking a department name in the department wise report. */
    public function departmentDashboard(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $departmentId = $this->resolveIdParam('de');
        $version      = $this->resolveReportVersion();

        $name = $departmentId !== '' ? $this->dashboardModel->getDepartmentName($departmentId) : null;

        if ($name === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $key = sprintf('rep_deptdash_%s_%s', $departmentId, str_replace(',', '_', $version));

        $stats = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getDepartmentDashboard($departmentId, $version)
        );

        return view('pages/super_admin/department_dashboard', $this->reportBaseData() + [
            'department_id'   => $departmentId,
            'department_name' => $name,
            'version'         => $version,
            'stats'           => $stats,
            'count_url'       => site_url('super-admin/view-count-list'),
        ]);
    }

    /** Scheme table of one department (old scheme_count()). Reuses the scheme report view. */
    public function departmentSchemeReport(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $departmentId = $this->resolveIdParam('de');
        $version      = $this->resolveReportVersion();

        $name = $departmentId !== '' ? $this->dashboardModel->getDepartmentName($departmentId) : null;

        if ($name === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $key = sprintf('rep_deptscheme_%s_%s', $departmentId, str_replace(',', '_', $version));

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getSchemeReportByDepartment($departmentId, $version)
        );

        return view('pages/super_admin/scheme_wise_report', $this->reportBaseData() + [
            'rows'          => $rows,
            'version'       => $version,
            'type'          => 0,                 // 0 = department mode: only the basic columns
            'title'         => [$name . ' - Schemes', ''],
            'filename'      => 'department_' . $departmentId . '_schemes',
            'back_url'      => site_url('super-admin/department-dashboard') . '?' . http_build_query(['de' => $departmentId, 'v' => $version]),
            'refresh_query' => ['de' => $departmentId, 'v' => $version],
        ]);
    }

    /** Scheme list of one department (old schemewise_count_list()). */
    public function departmentSchemeList(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $departmentId = $this->resolveIdParam('de');
        $version      = $this->resolveReportVersion();

        $name = $departmentId !== '' ? $this->dashboardModel->getDepartmentName($departmentId) : null;

        if ($name === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $key = sprintf('rep_deptschemelist_%s_%s', $departmentId, str_replace(',', '_', $version));

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getDepartmentSchemeCounts($departmentId, $version)
        );

        return view('pages/super_admin/department_scheme_list', $this->reportBaseData() + [
            'department_id'   => $departmentId,
            'department_name' => $name,
            'version'         => $version,
            'rows'            => $rows,
        ]);
    }

    /** District wise counts inside a department, optionally one scheme (old districtwise()). */
    public function departmentDistrictList(): string|RedirectResponse
    {
        if ($redirect = $this->reportGuard()) {
            return $redirect;
        }

        $departmentId = $this->resolveIdParam('de');
        $schemeId     = $this->resolveIdParam('schm_id');
        $version      = $this->resolveReportVersion();

        $name = $departmentId !== '' ? $this->dashboardModel->getDepartmentName($departmentId) : null;

        if ($name === null) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $key = sprintf('rep_deptdist_%s_%s_%s', $departmentId, $schemeId === '' ? 'all' : $schemeId, str_replace(',', '_', $version));

        $rows = $this->cachedReport(
            $key,
            fn(): array => $this->dashboardModel->getDepartmentDistrictWise($departmentId, $schemeId, $version)
        );

        return view('pages/super_admin/department_district_list', $this->reportBaseData() + [
            'department_id'   => $departmentId,
            'department_name' => $name,
            'scheme_id'       => $schemeId,
            'version'         => $version,
            'rows'            => $rows,
            'count_url'       => site_url('super-admin/view-count-list'),
        ]);
    }

// ----------------------------------------------------------------------
// Shared count list
// ----------------------------------------------------------------------

    /**
     * People / applications behind a count. One page for every report.
     *
     *   ?dist_id=02&metric=LoanDisbursed&f_type=2&v=2        member / district reports
     *   ?de=5&metric=fwdbank&src=dept&v=1                    department wise report (src=dept)
     *   ?dist_id=02&type=1&f_type=1&v=2                      old links (type 1, 2, 3)
     *   optional: de=<department id>, schm_id=<scheme id>, mela_phase=6 or 6_ssa, page=2
     *
     * An empty dist_id / de means all districts / all departments.
     */
    // public function viewCountList(): string|RedirectResponse
    // {
    //     if ($redirect = $this->reportGuard()) {
    //         return $redirect;
    //     }

    //     $districtId   = $this->resolveIdParam('dist_id');
    //     $departmentId = $this->resolveIdParam('de');
    //     $schemeId     = $this->resolveIdParam('schm_id');
    //     $version      = $this->resolveReportVersion();
    //     $selected     = (string) $this->request->getGet('mela_phase');
    //     $source       = (string) $this->request->getGet('src') === 'dept' ? 'dept' : 'member';

    //     // The department report counts members, so it is always "one row per application".
    //     $fType = $source === 'dept' ? 2 : $this->resolveFType();

    //     $metric = (string) $this->request->getGet('metric');

    //     if ($metric === '' && $source === 'member') {
    //         $metric = self::LEGACY_PENDING_TYPES[(int) $this->request->getGet('type')] ?? '';
    //     }

    //     $labels = $source === 'dept' ? self::DEPARTMENT_METRIC_LABELS : self::METRIC_LABELS;

    //     if (! isset($labels[$metric])) {
    //         throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
    //     }

    //     $phase   = (new CommonModel())->parseMelaPhaseSelection($selected);
    //     $page    = max(1, (int) $this->request->getGet('page'));
    //     $perPage = self::LIST_PER_PAGE;

    //     $result = $this->dashboardModel->getApplicationList(
    //         $districtId,
    //         $departmentId,
    //         $metric,
    //         $fType,
    //         $version,
    //         $phase['mela_phase'],
    //         $phase['is_ssa'],
    //         $page,
    //         $perPage,
    //         $schemeId,
    //         $source
    //     );

    //     // Heading: "<district or All Districts> / <department>"
    //     $title = $districtId !== '' ? ($this->dashboardModel->getDistrictName($districtId) ?? '') : 'All Districts';

    //     if ($departmentId !== '') {
    //         $title .= ' / ' . ($this->dashboardModel->getDepartmentName($departmentId) ?? '');
    //     }

    //     // Back link: the page the user most likely came from
    //     if ($source === 'dept') {
    //         $back = site_url('super-admin/department-wise-report') . '?' . http_build_query(['v' => $version, 'mela_phase' => $selected]);
    //     } elseif ($districtId !== '' && $departmentId !== '') {
    //         $back = site_url('super-admin/district-department-list') . '?' . http_build_query(['dcode' => $districtId, 'v' => $version, 'f_type' => $fType]);
    //     } elseif ($departmentId !== '') {
    //         $back = site_url('super-admin/department-district-list') . '?' . http_build_query(['de' => $departmentId, 'schm_id' => $schemeId, 'v' => $version]);
    //     } else {
    //         $back = site_url($fType === 1 ? 'super-admin/district-report-family-wise' : 'super-admin/district-report-member-wise')
    //             . '?' . http_build_query(['v' => $version, 'mela_phase' => $selected]);
    //     }

    //     $query = $this->request->getGet() ?? [];
    //     unset($query['page']);

    //     return view('pages/super_admin/view_count_list', $this->reportBaseData() + [
    //         'title'    => $title,
    //         'label'    => $labels[$metric],
    //         'back_url' => $back,
    //         'f_type'   => $fType,
    //         'rows'     => $result['rows'],
    //         'total'    => $result['total'],
    //         'page'     => $page,
    //         'per_page' => $perPage,
    //         'pages'    => max(1, (int) ceil($result['total'] / $perPage)),
    //         'query'    => $query,
    //     ]);
    // }




    private const BANK_METRIC_LABELS = [
    'Applicationsforwardedtobank' => 'Applications forwarded to bank',
    'Applicationsloansanction'    => 'Loan sanctioned',
    'Applicationsloandisbursed'   => 'Loan disbursed',
    'disbursal_pending'           => 'Pending for disbursal',
    'ApplicationsRejectedbybank'  => 'Applications rejected by bank',
    'ApplicationsPending'         => 'No action taken by bank',
    'adc_pending'                 => 'Rejected applications pending for approval / disapproval at ADC level',
];

/** Count list headings of the bank branch page (src=branch). */
private const BRANCH_METRIC_LABELS = [
    'fwd_to_bank'     => 'Applications forwarded to bank',
    'loan_sanctioned' => 'Loan sanctioned',
    'loan_disbursed'  => 'Loan disbursed',
    'rejectedby_bank' => 'Applications rejected by bank',
    'pending'         => 'Pending at bank',
    'adc_pending'     => 'Rejected applications pending for approval / disapproval at ADC level',
];

/** Branches of one bank (click on a bank name in the bank wise report). ?b=<bank id>&d=<district id>&v= */
public function branchWiseCount(): string|RedirectResponse
{
    if ($redirect = $this->reportGuard()) {
        return $redirect;
    }

    $bankId     = $this->resolveIdParam('b');
    $districtId = $this->resolveIdParam('d');
    $version    = $this->resolveReportVersion();

    $bankName = $bankId !== '' ? $this->dashboardModel->getBankName($bankId) : null;

    if ($bankName === null) {
        throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
    }

    $key = sprintf('rep_bankbranch_%s_%s_%s', $bankId, $districtId === '' ? 'all' : $districtId, str_replace(',', '_', $version));

    $rows = $this->cachedReport(
        $key,
        fn(): array => $this->dashboardModel->getBankBranchCounts($bankId, $districtId, $version)
    );

    return view('pages/super_admin/branch_wise_count', $this->reportBaseData() + [
        'bank_id'       => $bankId,
        'bank_name'     => $bankName,
        'district_id'   => $districtId,
        'district_name' => $districtId !== '' ? ($this->dashboardModel->getDistrictName($districtId) ?? '') : '',
        'version'       => $version,
        'rows'          => $rows,
        'count_url'     => site_url('super-admin/view-count-list'),
    ]);
}

/**
 * REPLACES viewCountList(). One page behind every count of every report.
 *
 *   src=member (default)  district / member reports   metric=LoanDisbursed ...   (+ old type=1|2|3)
 *   src=dept              department wise report      metric=fwdbank ...
 *   src=bank              bank wise + branch wise     metric=Applicationsloandisbursed ...
 *   src=branch            bank branch page            metric=loan_disbursed ...
 *
 * Filters (all optional, empty = all): dist_id, de (department), schm_id (scheme), bank_id, branch_id,
 * mp (raw mela phase). Other options: f_type, v, mela_phase=6 or 6_ssa, page.
 */
public function viewCountList(): string|RedirectResponse
{
    if ($redirect = $this->reportGuard()) {
        return $redirect;
    }

    $version  = $this->resolveReportVersion();
    $selected = (string) $this->request->getGet('mela_phase');

    $source = (string) $this->request->getGet('src');
    $source = in_array($source, ['dept', 'bank', 'branch'], true) ? $source : 'member';

    $filters = [
        'dist_id'   => $this->resolveIdParam('dist_id'),
        'de'        => $this->resolveIdParam('de'),
        'schm_id'   => $this->resolveIdParam('schm_id'),
        'bank_id'   => $this->resolveIdParam('bank_id'),
        'branch_id' => $this->resolveIdParam('branch_id'),
        'mp'        => $this->resolveIdParam('mp'),
    ];

    // Only the district / member reports have a family version, everything else counts members.
    $fType = $source === 'member' ? $this->resolveFType() : 2;

    $metric = (string) $this->request->getGet('metric');

    if ($metric === '' && $source === 'member') {
        $metric = self::LEGACY_PENDING_TYPES[(int) $this->request->getGet('type')] ?? '';
    }

    $labels = match ($source) {
        'dept'   => self::DEPARTMENT_METRIC_LABELS,
        'bank'   => self::BANK_METRIC_LABELS,
        'branch' => self::BRANCH_METRIC_LABELS,
        default  => self::METRIC_LABELS,
    };

    if (! isset($labels[$metric])) {
        throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
    }

    $phase   = (new CommonModel())->parseMelaPhaseSelection($selected);
    $page    = max(1, (int) $this->request->getGet('page'));
    $perPage = self::LIST_PER_PAGE;

    $result = $this->dashboardModel->getApplicationList(
        $metric,
        $source,
        $filters,
        $fType,
        $version,
        $phase['mela_phase'],
        $phase['is_ssa'],
        $page,
        $perPage
    );

    // Heading: district / department / bank / branch, whatever is filtered
    $parts = [
        $filters['dist_id'] !== '' ? ($this->dashboardModel->getDistrictName($filters['dist_id']) ?? '') : 'All Districts',
    ];

    if ($filters['de'] !== '') {
        $parts[] = $this->dashboardModel->getDepartmentName($filters['de']) ?? '';
    }

    if ($filters['bank_id'] !== '') {
        $parts[] = $this->dashboardModel->getBankName($filters['bank_id']) ?? '';
    }

    if ($filters['branch_id'] !== '') {
        $parts[] = $this->dashboardModel->getBranchName($filters['branch_id']) ?? '';
    }

    // Back link: the page the user most likely came from
    $v = ['v' => $version, 'mela_phase' => $selected];

    if ($source === 'dept') {
        $back = site_url('super-admin/department-wise-report') . '?' . http_build_query($v);
    } elseif ($source === 'bank' && $filters['branch_id'] !== '') {
        $back = site_url('super-admin/branch-wise-report') . '?' . http_build_query($v + ['d' => $filters['dist_id'] === '' ? 'all' : $filters['dist_id']]);
    } elseif ($source === 'bank') {
        $back = site_url('super-admin/bank-wise-report') . '?' . http_build_query($v + ['d' => $filters['dist_id'] === '' ? 'all' : $filters['dist_id']]);
    } elseif ($source === 'branch') {
        $back = site_url('super-admin/branch-wise-count') . '?' . http_build_query(['b' => $filters['bank_id'], 'd' => $filters['dist_id'], 'v' => $version]);
    } elseif ($filters['dist_id'] !== '' && $filters['de'] !== '') {
        $back = site_url('super-admin/district-department-list') . '?' . http_build_query(['dcode' => $filters['dist_id'], 'v' => $version, 'f_type' => $fType]);
    } elseif ($filters['de'] !== '') {
        $back = site_url('super-admin/department-district-list') . '?' . http_build_query(['de' => $filters['de'], 'schm_id' => $filters['schm_id'], 'v' => $version]);
    } else {
        $back = site_url($fType === 1 ? 'super-admin/district-report-family-wise' : 'super-admin/district-report-member-wise') . '?' . http_build_query($v);
    }

    $query = $this->request->getGet() ?? [];
    unset($query['page']);

    return view('pages/super_admin/view_count_list', $this->reportBaseData() + [
        'title'    => implode(' / ', array_filter($parts)),
        'label'    => $labels[$metric],
        'back_url' => $back,
        'f_type'   => $fType,
        'rows'     => $result['rows'],
        'total'    => $result['total'],
        'page'     => $page,
        'per_page' => $perPage,
        'pages'    => max(1, (int) ceil($result['total'] / $perPage)),
        'query'    => $query,
    ]);
}
}
