<?php
/**
 * api_team.php — Technical Team API endpoint for Zoloverse.
 * Handles public published member retrieval and administrator CRUD.
 */

declare(strict_types=1);
require_once __DIR__ . '/includes/init.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? $_POST['action'] ?? $_REQUEST['action'] ?? '';
if (($method === 'POST' || $method === 'GET') && $action === 'delete') {
    $method = 'DELETE';
}
if ($method === 'POST' && ($_POST['_method'] ?? '') === 'DELETE') {
    $method = 'DELETE';
}
if ($method === 'POST') {
    $dataCheck = read_json_body();
    if ($dataCheck && !empty($dataCheck->action) && $dataCheck->action === 'delete') {
        $method = 'DELETE';
    }
}

switch ($method) {
    case 'GET':
        handleGet();
        break;
    case 'POST':
        handlePost();
        break;
    case 'PUT':
        handlePut();
        break;
    case 'DELETE':
        handleDelete();
        break;
    default:
        json_error('Method Not Allowed', 405);
}

function handleGet(): void
{
    $admin = verifySessionToken(true);
    $id = isset($_GET['id']) ? (int)$_GET['id'] : null;
    $slug = isset($_GET['slug']) ? trim((string)$_GET['slug']) : null;
    $featured = isset($_GET['featured']) && $_GET['featured'] === '1';
    $statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
    $search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';

    $db = db();

    if ($id) {
        $sql = 'SELECT * FROM team_members WHERE id = ?';
        if (!$admin) {
            $sql .= " AND status = 'Published'";
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$id]);
        $member = $stmt->fetch();
        if (!$member) {
            json_error('Team member not found.', 404);
        }
        json_success('Team member loaded', ['member' => $member]);
    }

    if ($slug) {
        $sql = 'SELECT * FROM team_members WHERE slug = ?';
        if (!$admin) {
            $sql .= " AND status = 'Published'";
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([$slug]);
        $member = $stmt->fetch();
        if (!$member) {
            json_error('Team member not found.', 404);
        }
        json_success('Team member loaded', ['member' => $member]);
    }

    $sql = 'SELECT * FROM team_members';
    $where = [];
    $params = [];

    if (!$admin) {
        $where[] = "status = 'Published'";
    } elseif ($statusFilter !== '' && $statusFilter !== 'All') {
        $where[] = 'status = ?';
        $params[] = $statusFilter;
    }

    if ($featured) {
        $where[] = 'is_featured = 1';
    }

    if ($admin && $search !== '') {
        $where[] = '(full_name LIKE ? OR designation LIKE ? OR department LIKE ? OR short_bio LIKE ?)';
        $like = "%{$search}%";
        $params = array_merge($params, [$like, $like, $like, $like]);
    }

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY display_order ASC, id ASC';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $members = $stmt->fetchAll();

    json_success('Team members retrieved', ['members' => $members]);
}

function handlePost(): void
{
    $admin = requireAuth(true);
    $data = read_json_body();

    if (!$data || !require_fields($data, ['full_name', 'designation', 'short_bio', 'profile_image'])) {
        json_error('Full name, designation, short description, and profile photograph are required.');
    }

    $fields = extractAndValidateTeamFields($data);
    $slug = ensureUniqueTeamSlug(teamSlugify($fields['full_name']));

    $db = db();
    $stmt = $db->prepare(
        'INSERT INTO team_members (
            full_name, slug, designation, department, short_bio, full_bio,
            profile_image, whatsapp_url, instagram_url, facebook_url, linkedin_url,
            display_order, image_position, is_featured, status
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $fields['full_name'],
        $slug,
        $fields['designation'],
        $fields['department'],
        $fields['short_bio'],
        $fields['full_bio'],
        $fields['profile_image'],
        $fields['whatsapp_url'],
        $fields['instagram_url'],
        $fields['facebook_url'],
        $fields['linkedin_url'],
        $fields['display_order'],
        $fields['image_position'],
        $fields['is_featured'],
        $fields['status'],
    ]);

    $newId = (int)$db->lastInsertId();
    logAudit('CREATE_TEAM_MEMBER', "Added team member #{$newId}: {$fields['full_name']}", (int)$admin->id);
    json_success('Team member added successfully.', ['id' => $newId, 'slug' => $slug]);
}

function handlePut(): void
{
    $admin = requireAuth(true);
    $data = read_json_body();

    if (!$data || empty($data->id) || !require_fields($data, ['full_name', 'designation', 'short_bio', 'profile_image'])) {
        json_error('Member ID, full name, designation, short description, and profile photograph are required.');
    }

    $id = (int)$data->id;
    $db = db();

    $existsStmt = $db->prepare('SELECT id, slug FROM team_members WHERE id = ?');
    $existsStmt->execute([$id]);
    $existing = $existsStmt->fetch();
    if (!$existing) {
        json_error('Team member not found.', 404);
    }

    $fields = extractAndValidateTeamFields($data);
    $slug = ensureUniqueTeamSlug(teamSlugify($fields['full_name']), $id);

    $stmt = $db->prepare(
        'UPDATE team_members
         SET full_name = ?, slug = ?, designation = ?, department = ?, short_bio = ?, full_bio = ?,
             profile_image = ?, whatsapp_url = ?, instagram_url = ?, facebook_url = ?, linkedin_url = ?,
             display_order = ?, image_position = ?, is_featured = ?, status = ?
         WHERE id = ?'
    );
    $stmt->execute([
        $fields['full_name'],
        $slug,
        $fields['designation'],
        $fields['department'],
        $fields['short_bio'],
        $fields['full_bio'],
        $fields['profile_image'],
        $fields['whatsapp_url'],
        $fields['instagram_url'],
        $fields['facebook_url'],
        $fields['linkedin_url'],
        $fields['display_order'],
        $fields['image_position'],
        $fields['is_featured'],
        $fields['status'],
        $id,
    ]);

    logAudit('UPDATE_TEAM_MEMBER', "Updated team member #{$id}: {$fields['full_name']}", (int)$admin->id);
    json_success('Team member updated successfully.');
}

function handleDelete(): void
{
    $admin = requireAuth(true);
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? $_REQUEST['id'] ?? 0);
    if ($id <= 0) {
        $data = read_json_body();
        if ($data && !empty($data->id)) {
            $id = (int)$data->id;
        }
    }

    if ($id <= 0) {
        json_error('Valid team member ID is required.');
    }

    $db = db();
    $stmt = $db->prepare('SELECT full_name FROM team_members WHERE id = ?');
    $stmt->execute([$id]);
    $member = $stmt->fetch();
    if (!$member) {
        json_error('Team member not found.', 404);
    }

    $del = $db->prepare('DELETE FROM team_members WHERE id = ?');
    $del->execute([$id]);

    logAudit('DELETE_TEAM_MEMBER', "Deleted team member #{$id}: {$member['full_name']}", (int)$admin->id);
    json_success('Team member deleted successfully.');
}

function extractAndValidateTeamFields(object $data): array
{
    $fullName = trim((string)$data->full_name);
    $designation = trim((string)$data->designation);
    $department = !empty($data->department) ? trim((string)$data->department) : null;
    $shortBio = trim((string)$data->short_bio);
    $fullBio = !empty($data->full_bio) ? trim((string)$data->full_bio) : null;
    $profileImage = validateImageReference((string)$data->profile_image);

    $whatsappUrl = validateWhatsappInput($data->whatsapp_url ?? '');
    $instagramUrl = validateHttpUrl($data->instagram_url ?? '', 'Instagram URL');
    $facebookUrl = validateHttpUrl($data->facebook_url ?? '', 'Facebook URL');
    $linkedinUrl = validateHttpUrl($data->linkedin_url ?? '', 'LinkedIn URL');

    $imagePosition = strtolower(trim((string)($data->image_position ?? 'auto')));
    if (!in_array($imagePosition, ['auto', 'left', 'right'], true)) {
        $imagePosition = 'auto';
    }

    $status = trim((string)($data->status ?? 'Published'));
    if (!in_array($status, ['Draft', 'Published', 'Unpublished'], true)) {
        $status = 'Published';
    }

    return [
        'full_name'      => $fullName,
        'designation'    => $designation,
        'department'     => $department,
        'short_bio'      => $shortBio,
        'full_bio'       => $fullBio,
        'profile_image'  => $profileImage,
        'whatsapp_url'   => $whatsappUrl,
        'instagram_url'  => $instagramUrl,
        'facebook_url'   => $facebookUrl,
        'linkedin_url'   => $linkedinUrl,
        'display_order'  => isset($data->display_order) ? (int)$data->display_order : 0,
        'image_position' => $imagePosition,
        'is_featured'    => !empty($data->is_featured) ? 1 : 0,
        'status'         => $status,
    ];
}

function validateImageReference(string $raw): string
{
    $val = trim($raw);
    if ($val === '') {
        json_error('Profile photograph is required.');
    }
    if (preg_match('/^(javascript|data|vbscript):/i', $val)) {
        json_error('Invalid profile photograph path.');
    }
    if (preg_match('#^https?://#i', $val)) {
        if (!filter_var($val, FILTER_VALIDATE_URL)) {
            json_error('Invalid profile photograph URL.');
        }
        return $val;
    }
    if (strpos($val, '..') !== false) {
        json_error('Invalid profile photograph path.');
    }
    return ltrim($val, '/');
}

function validateHttpUrl($raw, string $label): ?string
{
    $val = trim((string)$raw);
    if ($val === '') {
        return null;
    }
    if (!preg_match('#^https?://#i', $val)) {
        $val = 'https://' . $val;
    }
    if (!filter_var($val, FILTER_VALIDATE_URL)) {
        json_error("Invalid {$label} format. Please provide a valid http(s) URL.");
    }
    $scheme = strtolower((string)parse_url($val, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)) {
        json_error("{$label} must use http or https.");
    }
    return $val;
}

function validateWhatsappInput($raw): ?string
{
    $val = trim((string)$raw);
    if ($val === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $val) || stripos($val, 'wa.me/') !== false || stripos($val, 'whatsapp.com/') !== false) {
        return validateHttpUrl($val, 'WhatsApp URL');
    }
    $digits = preg_replace('/[^0-9]/', '', $val);
    if (strlen($digits) < 7 || strlen($digits) > 15) {
        json_error('Invalid WhatsApp input. Enter a valid phone number with country code or a https://wa.me/... URL.');
    }
    return 'https://wa.me/' . $digits;
}

function teamSlugify(string $text): string
{
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    if (function_exists('iconv')) {
        $converted = @iconv('utf-8', 'us-ascii//TRANSLIT', $text);
        if ($converted !== false) {
            $text = $converted;
        }
    }
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    return strtolower($text) ?: 'member';
}

function ensureUniqueTeamSlug(string $slug, int $excludeId = 0): string
{
    $db = db();
    $baseSlug = $slug;
    $counter = 1;

    while (true) {
        $sql = 'SELECT id FROM team_members WHERE slug = ?';
        $params = [$slug];
        if ($excludeId > 0) {
            $sql .= ' AND id != ?';
            $params[] = $excludeId;
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $baseSlug . '-' . (++$counter);
    }
}
