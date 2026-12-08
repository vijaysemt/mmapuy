<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\SharedModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Pages that several user types use (super admin, SLBC, branch, district, ADC, department ...).
 *
 * One method per module. What a user may see in a module comes from his role and his session
 * (see app/Config/Shared.php), never from the URL.
 *
 * Modules: family search, docs requests count.
 *
 * To add a shared module:
 *   1. an entry in Config\Shared::$modules
 *   2. a method here (start it with $access = $this->access('<module>'))
 *   3. a section in SharedModel
 *   4. a view folder app/Views/pages/shared/<module>/
 *   5. a route  shared/<module>
 */
class SharedController extends BaseController
{
    // ======================================================================
    // MODULE: family search           GET shared/family-search?family_id=1234567&v=1
    //
    // Replaces Slbc_admin::search_by_family_id(), Branch_user::search_by_family_id() and the super admin copy.
    // ======================================================================

    public function familySearch(): string|RedirectResponse
    {
        if ($redirect = $this->loginRedirect()) {
            return $redirect;
        }

        $access = $this->access('family_search');

        // the search is read only, do not keep the session locked
        session_write_close();

        $familyId = trim((string) $this->request->getGet('family_id'));
        $searched = $familyId !== '';
        $error    = '';
        $rows     = [];

        if ($searched && preg_match('/^[A-Za-z0-9_-]{1,30}$/', $familyId) !== 1) {
            $error = 'Please enter a valid family id (letters, numbers, - and _ only).';
        } elseif ($searched) {
            $rows = (new SharedModel())->searchFamily(
                $familyId,
                $access['scope'],
                (bool) $access['profile']['forwardedOnly'],
                $this->version()
            );
        }

        return view('pages/shared/family_search/search', $this->pageData() + [
            'family_id' => $familyId,
            'searched'  => $searched,
            'error'     => $error,
            'rows'      => $rows,
            'actions'   => $access['profile']['actions'],     // null = no Action column
            'version'   => $this->version(),
        ]);
    }

    // ======================================================================
    // MODULE: docs requests count
    //
    //   GET shared/docs-requests-dashboard?v=1                       the report cards the user may open
    //   GET shared/docs-requests?by=district|department|bank&v=1    one row per district / department / bank
    //   GET shared/docs-requests?by=bank&id=3&v=1                    the branches of one district / department / bank
    //
    // Replaces the docs request pages of super admin, SLBC, ADC, LDM and bank users.
    // The reports and the scope (district / bank) of every user type are in Config\Shared.
    // ======================================================================

    public function docsRequestsDashboard(): string|RedirectResponse
    {
        if ($redirect = $this->loginRedirect()) {
            return $redirect;
        }

        $access = $this->access('docs_requests');

        return view('pages/shared/docs_requests/dashboard', $this->pageData() + [
            'reports' => $access['profile']['reports'],
            'version' => $this->version(),
        ]);
    }

    public function docsRequests(): string|RedirectResponse
    {
        if ($redirect = $this->loginRedirect()) {
            return $redirect;
        }

        $access = $this->access('docs_requests');
        $by     = (string) $this->request->getGet('by');

        // a user can only open the reports of his profile
        if (! in_array($by, $access['profile']['reports'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        $id      = $this->idParam('id');
        $version = $this->version();
        $model   = new SharedModel();

        // drill down: the id must exist (the scope of the user is still applied to the numbers)
        $label = null;

        if ($id !== '') {
            $label = $model->getDocsRequestLabel($by, $id);

            if ($label === null) {
                throw PageNotFoundException::forPageNotFound();
            }
        }

        session_write_close();

        return view('pages/shared/docs_requests/report', $this->pageData() + [
            'by'      => $by,
            'id'      => $id,
            'label'   => $label,
            'version' => $version,
            'rows'    => $model->getDocsRequestsCount($by, $access['scope'], $version, $id),
        ]);
    }

    // ======================================================================
    // Helpers used by every shared module
    // ======================================================================

    /** Redirect to the login page when nobody is logged in. */
    private function loginRedirect(): ?RedirectResponse
    {
        return session()->get('isLoggedIn') ? null : redirect()->to(site_url('login'));
    }

    /**
     * What the logged-in user may do in a module: his profile and his scope.
     * A role without a profile, or a profile whose scope value is missing in the session, gets a 404
     * (the module is never opened unrestricted).
     *
     * @return array{profile:array<string,mixed>,scope:array<string,string>}
     */
    private function access(string $module): array
    {
        $session = session();
        $role    = (string) $session->get('roleid');
        $config  = config('Shared')->modules[$module] ?? null;

        $profileName = $config['roleProfiles'][$role] ?? null;
        $profile     = $profileName !== null ? ($config['profiles'][$profileName] ?? null) : null;

        if ($profile === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        // filter => value, from the session
        $user  = (array) ($session->get('userdata') ?? []);
        $scope = [];

        foreach ($profile['scope'] as $filter => $sessionKey) {
            $value = trim((string) ($user[$sessionKey] ?? $session->get($sessionKey) ?? ''));

            if ($value === '') {
                throw PageNotFoundException::forPageNotFound();
            }

            $scope[$filter] = $value;
        }

        return ['profile' => $profile, 'scope' => $scope];
    }

    /** Variables the layout (header / menu / footer) needs. */
    private function pageData(): array
    {
        $session = session();
        $role    = (string) $session->get('roleid');

        return [
            'role'       => $role,
            'user'       => $session->get('userdata') ?? [],
            'headerOnly' => in_array($role, config('AuthRoles')->headerOnlyRoles, true),
        ];
    }

    private function version(): string
    {
        $v = trim((string) $this->request->getGet('v'));

        return preg_match('/^[12](,[12])?$/', $v) === 1 ? $v : '1';
    }

    /** A safe id from the query string (codes like "02"), or ''. */
    private function idParam(string $name): string
    {
        $value = trim((string) $this->request->getGet($name));

        return preg_match('/^[A-Za-z0-9_-]{1,10}$/', $value) === 1 ? $value : '';
    }
}