
<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Home
$routes->get('/', 'HomeController::index');

// Scheme AJAX Routes
$routes->group('schemes', static function ($routes) {
    $routes->post('list', 'HomeController::getAllSchemes');
    $routes->post('list-by-id', 'HomeController::getSchemesById');
    $routes->post('details-by-id', 'HomeController::getSchemeDetailsById');
});

// Document Routes
$routes->get('download-documents', 'HomeController::downloadDocuments');

// Authentication Routes
$routes->get('login', 'LoginController::index');
$routes->get('password-login', 'LoginController::passwordLogin');

// OTP Authentication
$routes->post('login/validate-otp', 'LoginController::validateOtp');
// Mobile OTP journey
// $routes->post('/show-otp', 'LoginController::showOtp');
// $routes->get('/mobile-otp', 'LoginController::mobileOtp');
// $routes->post('/demo-verify-otp', 'LoginController::demoVerifyOtp');

// // Password login journey
// $routes->post('/demo-password-login', 'LoginController::demoPasswordLogin');

// // Dashboard
// $routes->get('/dashboard', 'LoginController::dashboard');




$routes->group('auth', ['namespace' => 'App\Controllers\Auth'], static function ($routes) {

    // OTP login
    $routes->get('login', 'AuthController::index');
    $routes->post('send-otp', 'AuthController::sendOtp');

    $routes->get('verify-otp', 'AuthController::otpPage');
    $routes->post('verify-otp', 'AuthController::verifyOtp');

    // Password login
    $routes->get('password-login', 'AuthController::passwordPage');
    $routes->post('password-login', 'AuthController::passwordLogin');

    // Set password
    $routes->get('set-password', 'AuthController::setPasswordPage');
    $routes->post('set-password', 'AuthController::setPassword');

    // Logout
    $routes->get('logout', 'AuthController::logout');
});

// Friendly URLs
// $routes->get('login', '\App\Controllers\Auth\AuthController::index');
// $routes->get('password-login', '\App\Controllers\Auth\AuthController::passwordPage');

$routes->group('', ['filter' => 'auth'], function ($routes) {

    $routes->get('district-user/dashboard', 'Dashboard\DashboardController::index', ['filter' => 'role:1']);
    $routes->get('cm/dashboard', 'Dashboard\DashboardController::index');
    $routes->get('adc-user/dashboard', 'Dashboard\DashboardController::index', ['filter' => 'role:8']);
    $routes->get('super-admin/dashboard', 'SuperAdminController::index', ['filter' => 'role:9']);
    $routes->get('slbc-admin/dashboard', 'Dashboard\DashboardController::index', ['filter' => 'role:10']);
    $routes->get('ldm-user/dashboard', 'Dashboard\DashboardController::index', ['filter' => 'role:11']);
    $routes->get('controlling-heads/dashboard', 'Dashboard\DashboardController::index', ['filter' => 'role:18']);
});

// Dashboard statistics API
$routes->get('api/super-admin/dashboard-stats', 'SuperAdminController::stats');

$routes->group('department-user', static function ($routes) {
     $routes->get('dashboard', 'Dashboard\DashboardController::index', ['filter' => 'role:3']);
});

$routes->group('department-district-user', static function ($routes) {
    $routes->get('dashboard', 'Dashboard\DashboardController::index', ['filter' => 'role:6']);
});



$routes->group('super-admin', static function ($routes) {

    $routes->get('district-report-dashboard',             'SuperAdminController::districtReportDashboard');
    $routes->get('district-report-family-wise', 'SuperAdminController::districtReportFamilyWise');
    $routes->get('district-report-member-wise', 'SuperAdminController::districtReportMemberWise');

    $routes->get('department-wise-report',    'SuperAdminController::departmentWiseReport');

    $routes->get('bank-dashboard',            'SuperAdminController::bankDashboard');
    $routes->get('bank-wise-report',   'SuperAdminController::bankWiseReport');
    $routes->get('branch-wise-report', 'SuperAdminController::branchWiseReport');

    $routes->get('scheme-report-dashboard', 'SuperAdminController::schemeReportDashboard');
    $routes->get('scheme-wise-report',      'SuperAdminController::schemeWiseReport');
    $routes->get('district-dashboard',       'SuperAdminController::districtDashboard');      // ?dcode=02&f_type=1|2&v=
    $routes->get('district-department-list', 'SuperAdminController::districtDepartmentList'); // ?dcode=02&f_type=1|2&v=
    $routes->get('district-scheme-list',     'SuperAdminController::districtSchemeList');
    $routes->get('district-rejected-list',   'SuperAdminController::districtRejectedList');
    $routes->get('view-count-list',        'SuperAdminController::viewCountList');


    $routes->get('department-dashboard',       'SuperAdminController::departmentDashboard');       // ?de=5&v=   (department name in the department report)
    $routes->get('department-scheme-report',   'SuperAdminController::departmentSchemeReport');    // ?de=5&v=
    $routes->get('department-scheme-list',     'SuperAdminController::departmentSchemeList');      // ?de=5&v=
    $routes->get('department-district-list',   'SuperAdminController::departmentDistrictList');

    $routes->get('district-wise-count', 'SuperAdminController::districtWiseCount');

    $routes->get('branch-wise-count', 'SuperAdminController::branchWiseCount');


    $routes->get('adc-request-report', 'SuperAdminController::adcRequestReport');


    

    $routes->get('schemewise-report', 'SuperAdminController::schemeWiseReport');

    $routes->get('calling-status', 'SuperAdminController::callingStatus');

    $routes->get('historical-data', 'SuperAdminController::historicalData');

    $routes->get('docs-requests-dashboard', 'SuperAdminController::docsRequestsDashboard');
});


// Shared modules (family search, etc.)
$routes->group('shared', static function ($routes) {

    // family search                       ?family_id=1234567&v=1
    $routes->get('family-search', 'SharedController::familySearch');

    // docs requests count
    $routes->get('docs-requests-dashboard', 'SharedController::docsRequestsDashboard');   // ?v=1
    $routes->get('docs-requests',           'SharedController::docsRequests');  
    
     $routes->get('bank-documents', 'SharedController::bankDocuments');// ?by=district|department|bank&id=&v=1

    // next shared module:  $routes->get('<module>', 'SharedController::<method>');
});
