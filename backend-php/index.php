<?php
// =============================================================
//  AISU Backend — index.php (PHP Router / Entry Point)
//  Mirrors Flask app.py with all blueprint routes
// =============================================================

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Max-Age: 3600');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/utils.php';
require_once __DIR__ . '/jwt_handler.php';

// ── Parse request ────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'];
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Remove base path if running in subdirectory
$basePath = dirname($_SERVER['SCRIPT_NAME']);
if ($basePath !== '/' && $basePath !== '\\') {
    $uri = substr($uri, strlen($basePath));
}
$uri = '/' . ltrim($uri, '/');

// ── Route map ────────────────────────────────────────────────
// Root
if ($uri === '/' && $method === 'GET') {
    echo json_encode([
        'status'  => 'AISU Backend Running (PHP)',
        'version' => '2.1.0-php',
        'docs'    => '/api/health',
    ]);
    exit;
}

// Health + Dashboard Stats
if ($uri === '/api/health' && $method === 'GET') {
    $pm  = DB::findAll('primary_members');
    $sm  = DB::findAll('student_members');
    $cmp = DB::findAll('complaints');
    $crt = DB::findAll('certificates');

    // Status breakdowns
    $pmPending  = count(array_filter($pm, fn($m) => ($m['status'] ?? '') === 'pending'));
    $pmApproved = count(array_filter($pm, fn($m) => ($m['status'] ?? '') === 'approved'));
    $pmRejected = count(array_filter($pm, fn($m) => ($m['status'] ?? '') === 'rejected'));
    $smPending  = count(array_filter($sm, fn($s) => ($s['status'] ?? '') === 'pending'));
    $smApproved = count(array_filter($sm, fn($s) => ($s['status'] ?? '') === 'approved'));
    $cmpPending = count(array_filter($cmp, fn($c) => in_array($c['status'] ?? '', ['pending', 'under_review'])));
    $cmpResolved= count(array_filter($cmp, fn($c) => in_array($c['status'] ?? '', ['resolved', 'closed'])));

    echo json_encode([
        'status'      => 'ok',
        'service'     => 'AISU API v2.1 (PHP)',
        'collections' => [
            'primary_members' => count($pm),
            'student_members' => count($sm),
            'complaints'      => count($cmp),
            'competitions'    => DB::count('competitions'),
            'certificates'    => count($crt),
            'cert_templates'  => DB::count('cert_templates'),
            'internships'     => DB::count('internships'),
            'innovations'     => DB::count('innovations'),
            'affiliations'    => DB::count('affiliations'),
        ],
        'breakdown' => [
            'pm_pending'   => $pmPending,
            'pm_approved'  => $pmApproved,
            'pm_rejected'  => $pmRejected,
            'sm_pending'   => $smPending,
            'sm_approved'  => $smApproved,
            'cmp_pending'  => $cmpPending,
            'cmp_resolved' => $cmpResolved,
        ],
    ]);
    exit;
}

// ── Route to blueprints ──────────────────────────────────────
$routes = [
    '/api/auth'           => 'routes/auth.php',
    '/api/members'        => 'routes/members.php',
    '/api/students'       => 'routes/students.php',
    '/api/complaints'     => 'routes/complaint.php',
    '/api/contact'        => 'routes/contact.php',
    '/api/internship'     => 'routes/internship.php',
    '/api/affiliation'    => 'routes/affiliation.php',
    '/api/certs'          => 'routes/certs.php',
    '/api/admin'          => 'routes/admin.php',
    '/api/competitions'   => 'routes/competition.php',
    '/api/icell'          => 'routes/icell.php',
    '/api/quiz'           => 'routes/quiz.php',
    '/api/newsletter'     => 'routes/newsletter.php',
    '/api/cert-templates' => 'routes/cert_templates.php',
    '/api/rbac'           => 'routes/rbac.php',
];

foreach ($routes as $prefix => $file) {
    if (strpos($uri, $prefix) === 0) {
        // Extract sub-path after prefix
        $subPath = substr($uri, strlen($prefix)) ?: '/';
        if ($subPath === '') $subPath = '/';

        $routeFile = __DIR__ . '/' . $file;
        if (file_exists($routeFile)) {
            // Make $subPath and $method available to route files
            $GLOBALS['SUB_PATH'] = $subPath;
            $GLOBALS['METHOD']   = $method;
            require $routeFile;
        } else {
            err('Route handler not found', 500);
        }
        exit;
    }
}

// ── 404 ──────────────────────────────────────────────────────
http_response_code(404);
echo json_encode(['success' => false, 'message' => 'Endpoint not found']);
