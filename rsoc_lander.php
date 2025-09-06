<?php
/****************************************************
 * AILANDER — Single-file Campaign Manager (Light Theme)
 * - Email-scoped (?email=...)
 * - Create/Update fields depend on mode_type:
 *   • AI: title, brand, country, keywords, mode, fields_csv, reference_url (optional), domain_name
 *   • DIRECT: title, domain_name, reference_url (REQUIRED), relative_dir (RELATIVE/HOMEPAGE)
 * - mode_type dropdown (AI/DIRECT) on create + edit
 * - title mirrored to category (create + update)
 * - type='AILANDER', status default DRAFT
 * - Edit: any change forces status=DRAFT + banner
 * - Editor opens only if status=LIVE and url is set
 * - Editor Save posts ONLY to:
 *   $POST_ENDPOINT_BASE?id=<campaign_id>[&mode_type=...][&relative_dir=...]
 *   with POST body: html=<content>
 * - If DB row lacks mode_type, assume AI for UI/logic.
 *   If DIRECT and relative_dir blank, assume RELATIVE (not HOMEPAGE).
 ****************************************************/

/////// CONFIG ///////
$DB_HOST = "hasoffer.cox4lpm9fmfk.ap-southeast-1.rds.amazonaws.com";
$DB_USER = "root";
$DB_PASS = "shreyans";
$DB_NAME = "hasoffer";
$POST_ENDPOINT_BASE = "https://www.serviceclic.com/rtbpages/rsoc_post.php";

/////// BOOT ///////
$mysqli = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($mysqli->connect_errno) { http_response_code(500); die("DB connection failed: ".$mysqli->connect_error); }
// $mysqli->set_charset("utf8mb4");

function require_email_param() {
  $email = $_GET['email'] ?? '';
  $email = trim($email);
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400); die("Valid ?email=... is required");
  }
  return $email;
}
$email = require_email_param();

/////// HELPERS ///////
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function render_header($title, $email){
  $msg = $_GET['msg'] ?? '';
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
  echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
  echo '<title>'.h($title).'</title>';
  echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
  echo '<style>
    body { background:#f8f9fa; color:#212529; }
    .card { border-radius:1.25rem; background:#ffffff; }
    .form-control,.form-select { background:#ffffff; color:#212529; border-color:#ced4da }
    .form-control::placeholder { color:#6c757d }
    .table thead th { color:#212529; border-bottom:2px solid #dee2e6 }
    .table tbody td { border-color:#dee2e6 }
    a.disabled { pointer-events:none; opacity:.5 }
    .text-xs { font-size:.85rem }
    .d-none { display:none !important; }
  </style>';
  echo '</head><body class="container py-4">';
  echo '<div class="d-flex justify-content-between align-items-center mb-3">
          <h1 class="fw-bold">🤖 AILANDER Campaigns</h1>
          <div>
            <span class="badge text-bg-info">'.h($email).'</span>
            <span class="badge text-bg-secondary">type=AILANDER</span>
          </div>
        </div>';
  if ($msg) {
    echo '<div class="alert alert-warning mb-3">'.h($msg).'</div>';
  }
}
function render_footer(){
  echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>';
  echo '<script>
window.onload = function() {
  var height = document.body.scrollHeight;
  window.parent.postMessage({ iframeHeight: height }, "*");
};
</script>';
  echo '</body></html>';
}
function back_link($email){
  return '<a href="?email='.urlencode($email).'" class="btn btn-secondary btn-sm">Back</a>';
}
function country_options($selected = 'India'){
  $countries = [
    "India","United States","United Kingdom","Singapore","Australia","Canada",
    "Germany","France","United Arab Emirates","Indonesia","Malaysia","Philippines"
  ];
  $html = '';
  foreach ($countries as $c) {
    $sel = ($c === $selected) ? ' selected' : '';
    $html .= '<option value="'.h($c).'"'.$sel.'>'.h($c).'</option>';
  }
  return $html;
}
function domain_options($selected = 'serviceclic.com'){
  $domains = ["serviceclic.com"];
  $html = '';
  foreach ($domains as $d) {
    $sel = ($d === $selected) ? ' selected' : '';
    $html .= '<option value="'.h($d).'"'.$sel.'>'.h($d).'</option>';
  }
  return $html;
}
function relative_dir_options($selected = 'RELATIVE'){
  $dirs = ["RELATIVE","HOMEPAGE"];
  $html = '';
  foreach ($dirs as $d) {
    $sel = ($d === $selected) ? ' selected' : '';
    $html .= '<option value="'.h($d).'"'.$sel.'>'.h($d).'</option>';
  }
  return $html;
}

/////// ROUTER ///////
$action = $_GET['action'] ?? '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
  if ($action==='create') do_create($mysqli, $email);
  elseif ($action==='update') do_update($mysqli, $email);
  elseif ($action==='delete') do_delete($mysqli, $email);
  elseif ($action==='savehtml') do_savehtml($mysqli, $email, $POST_ENDPOINT_BASE);
  exit;
} else {
  if ($action==='edit') view_edit($mysqli, $email);
  elseif ($action==='editor') view_editor($mysqli, $email);
  else view_index($mysqli, $email);
  exit;
}

/////// VIEWS + HANDLERS ///////

function view_index(mysqli $db, string $email){
  render_header("AILANDER — List", $email);

  // CREATE CARD
  echo '<div class="card shadow mb-4">
          <div class="card-header border-0"><h5 class="mb-0">Add New Lander</h5></div>
          <div class="card-body">
            <form method="POST" action="?action=create&email='.urlencode($email).'" class="row g-3">

              <div class="col-md-6">
                <label class="form-label">Title* <span class="text-xs text-secondary">(also saved to Category)</span></label>
                <input class="form-control" name="title" placeholder="e.g., SmileCare Dental Implants India" required>
              </div>

              <div class="col-md-3">
                <label class="form-label">Mode Type*</label>
                <select class="form-select" name="mode_type" id="mode_type_create" required>
                  <option value="AI" selected>AI</option>
                  <option value="DIRECT">DIRECT</option>
                </select>
              </div>

              <div class="col-md-3">
                <label class="form-label">Domain Name*</label>
                <select class="form-select" name="domain_name" required>'.domain_options("serviceclic.com").'</select>
              </div>

              <div class="col-md-6">
                <label class="form-label" id="ref_url_label_create">Reference URL (optional)</label>
                <input class="form-control" type="url" name="reference_url" id="reference_url_create" placeholder="https://...">
              </div>

              <!-- AI-only group -->
              <div class="col-12" id="ai_group_create">
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label">Brand*</label>
                    <input class="form-control" name="brand" placeholder="Brand name">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Country*</label>
                    <select class="form-select" name="country">'.country_options("India").'</select>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Keywords* <span class="text-xs text-secondary">(comma-separated)</span></label>
                    <input class="form-control" name="keywords" placeholder="cost, painless, reviews">
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Mode*</label>
                    <select class="form-select" name="mode">
                      <option value="light">Light</option>
                      <option value="dark">Dark</option>
                    </select>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Fields (CSV)*</label>
                    <input class="form-control" name="fields_csv" placeholder="name,email,phone">
                  </div>
                </div>
              </div>

              <!-- DIRECT-only group -->
              <div class="col-12 d-none" id="direct_group_create">
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label">Relative Dir (DIRECT only)</label>
                    <select class="form-select" name="relative_dir" id="relative_dir_create">
                      '.relative_dir_options("RELATIVE").'
                    </select>
                    <div class="form-text">Default is <strong>RELATIVE</strong>. Other option is <strong>HOMEPAGE</strong>.</div>
                  </div>
                </div>
              </div>

              <div class="col-12">
                <div class="alert alert-info mb-0">
                  New landers are saved as <strong>DRAFT</strong>. The editor unlocks only when <strong>status=LIVE</strong> and <strong>URL</strong> is set.
                </div>
              </div>
              <div class="col-12 mt-2">
                <button class="btn btn-primary px-4">➕ Add</button>
              </div>
            </form>
          </div>
        </div>';

  // LIST CARD
  echo '<div class="card shadow">
          <div class="card-header border-0"><h5 class="mb-0">Your AILANDER Campaigns</h5></div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table align-middle mb-0">
                <thead><tr>
                  <th>#</th><th>Title</th><th>Brand</th><th>Country</th>
                  <th>Domain</th><th>Keywords</th><th>Mode</th><th>Mode Type</th><th>RelDir</th>
                  <th>Status</th><th>URL</th><th class="text-end">Actions</th>
                </tr></thead><tbody>';

  $stmt = $db->prepare("SELECT * FROM campaigns WHERE type='AILANDER' AND email=? ORDER BY id DESC");
  $stmt->bind_param("s", $email); $stmt->execute(); $res = $stmt->get_result();
  while ($r = $res->fetch_assoc()){
    $isLive = strtoupper($r['status'] ?? '') === 'LIVE';
    $canEditor = $isLive && !empty($r['url']);
    $urlForRow = $r['url'] ?? '';

    $dispModeType = strtoupper($r['mode_type'] ?? '');
    if ($dispModeType === '') $dispModeType = 'AI'; // assume AI if missing

    $dispRelDir = $r['relative_dir'] ?? '';
    if ($dispModeType === 'DIRECT') {
      $dispRelDir = $dispRelDir ?: 'RELATIVE'; // assume RELATIVE if DIRECT but blank
    }

    echo '<tr>
      <td>'.(int)$r['id'].'</td>
      <td>'.h($r['title'] ?? '').'</td>
      <td>'.h($r['brand'] ?? '').'</td>
      <td>'.h($r['country'] ?? '').'</td>
      <td>'.h($r['domain_name'] ?? '').'</td>
      <td class="text-truncate" style="max-width:220px;">'.h($r['keyword'] ?? '').'</td>
      <td><span class="badge text-bg-secondary">'.h($r['mode'] ?? 'light').'</span></td>
      <td><span class="badge text-bg-info">'.h($dispModeType).'</span></td>
      <td>'.h($dispRelDir).'</td>
      <td><span class="badge '.($isLive?'text-bg-success':'text-bg-warning').'">'.h(strtoupper($r['status'])).'</span></td>
      <td class="text-truncate" style="max-width:220px;">'.($urlForRow?'<a class="link-info" target="_blank" href="'.h($urlForRow).'">open</a>':'<span class="text-secondary">—</span>').'</td>
      <td class="text-end d-flex gap-1 justify-content-end">';

    if ($isLive) {
      echo '<button type="button"
                class="btn btn-sm btn-outline-info"
                data-bs-toggle="modal"
                data-bs-target="#fetchHelpListModal"
                data-url="'.h($urlForRow).'">
              Fetch URL Help
            </button>';
    }

    echo '  <a href="?action=edit&id='.(int)$r['id'].'&email='.urlencode($email).'" class="btn btn-sm btn-outline-warning">Edit</a>
            <form method="POST" action="?action=delete&email='.urlencode($email).'" style="display:inline" onsubmit="return confirm(\'Delete this lander?\')">
              <input type="hidden" name="id" value="'.(int)$r['id'].'">
              <button class="btn btn-sm btn-outline-danger">Delete</button>
            </form>
            <a href="?action=editor&id='.(int)$r['id'].'&email='.urlencode($email).'" class="btn btn-sm btn-info '.($canEditor?'':'disabled').'"
               title="'.($canEditor?'Open dual editor':'Editor only when URL exists and status=LIVE').'">Editor</a>
      </td>
    </tr>';
  }
  $stmt->close();

  echo '    </tbody></table></div></div></div>';

  // Reusable modal for "Fetch URL Help" in the list
  echo '
  <div class="modal fade" id="fetchHelpListModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Fetch URL Help</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-2"><strong>Current URL:</strong></div>
          <div class="p-2 border rounded bg-light"><code id="listHelpUrl">—</code></div>
          <div class="mt-3 mb-2"><strong>Use with tracking &amp; sheet:</strong></div>
          <div class="p-2 border rounded bg-light"><code id="listHelpUrlAppended">—</code></div>
          <ol class="my-3">
            <li>Use the appended URL to include <code>fb_pixelid</code> and <code>spread_id</code>.</li>
            <li>Share the Google Sheet with edit access to:<br>
              <div class="mt-2 p-2 border rounded bg-light">
                <code>headerbidding@massive-carrier-175614.iam.gserviceaccount.com</code>
              </div>
              so lead data can be pushed automatically.
            </li>
          </ol>
          <p class="text-muted text-xs mb-0">Tip: align sheet columns with your Fields CSV.</p>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    // Fetch URL Help (List)
    const fetchHelpListModal = document.getElementById("fetchHelpListModal");
    fetchHelpListModal?.addEventListener("show.bs.modal", (event) => {
      const button = event.relatedTarget;
      const url = (button?.getAttribute("data-url") || "").trim();
      const codeBase = document.getElementById("listHelpUrl");
      const codeApp = document.getElementById("listHelpUrlAppended");
      codeBase.textContent = url || "— not set —";
      if (url) {
        const sep = url.includes("?") ? "&" : "?";
        codeApp.textContent = url + sep + "fb_pixelid=YOUR_PIXEL_ID&spread_id=YOUR_SHEET_ID";
      } else {
        codeApp.textContent = "— URL not set —";
      }
    });

    // Toggle groups on Create (+ make reference_url required for DIRECT)
    const modeTypeCreate = document.getElementById("mode_type_create");
    const aiGroupCreate  = document.getElementById("ai_group_create");
    const dirGroupCreate = document.getElementById("direct_group_create");
    const refUrlInputC   = document.getElementById("reference_url_create");
    const refUrlLabelC   = document.getElementById("ref_url_label_create");

    function updateCreateGroups(){
      if (!modeTypeCreate) return;
      const isDirect = modeTypeCreate.value === "DIRECT";
      aiGroupCreate?.classList.toggle("d-none", isDirect);
      dirGroupCreate?.classList.toggle("d-none", !isDirect);

      // Required flags for AI-only fields
      aiGroupCreate?.querySelectorAll("input,select").forEach(el => {
        if (["brand","country","keywords","mode","fields_csv"].includes(el.name)) {
          el.required = !isDirect;
        }
      });

      // Reference URL requirement + label
      if (refUrlInputC && refUrlLabelC) {
        refUrlInputC.required = isDirect;
        refUrlLabelC.textContent = isDirect ? "Reference URL*" : "Reference URL (optional)";
      }
    }
    modeTypeCreate?.addEventListener("change", updateCreateGroups);
    updateCreateGroups();
  </script>';

  render_footer();
}

function do_create(mysqli $db, string $email){
  // Basics (shared)
  $title = trim($_POST['title'] ?? '');
  $domain_name = trim($_POST['domain_name'] ?? '');
  $reference_url = trim($_POST['reference_url'] ?? '');
  $mode_type = strtoupper(trim($_POST['mode_type'] ?? 'AI'));
  if ($mode_type !== 'DIRECT') $mode_type = 'AI';

  // AI fields
  $brand = trim($_POST['brand'] ?? '');
  $country = trim($_POST['country'] ?? '');
  $keywords = trim($_POST['keywords'] ?? '');
  $mode = $_POST['mode'] ?? 'light';
  $fields_csv = trim($_POST['fields_csv'] ?? '');

  // DIRECT field
  $relative_dir = trim($_POST['relative_dir'] ?? '');

  // Validation varies by mode_type
  if ($mode_type === 'DIRECT') {
    if (!$title || !$domain_name) { http_response_code(400); die("Title and Domain Name are required for DIRECT."); }
    if ($reference_url === '') { http_response_code(400); die("Reference URL is required for DIRECT."); }
    // Normalize relative_dir for DIRECT
    $relative_dir = ($relative_dir === 'HOMEPAGE') ? 'HOMEPAGE' : 'RELATIVE';
    // Clear AI-only fields (server-side)
    $brand = $brand ?: '';
    $country = $country ?: '';
    $keywords = $keywords ?: '';
    $fields_csv = $fields_csv ?: '';
    $mode = $mode ?: 'light';
  } else { // AI
    if (!$title || !$domain_name || !$brand || !$country || !$keywords || !$fields_csv) {
      http_response_code(400); die("Missing required fields for AI mode.");
    }
    $relative_dir = ''; // not used
    $mode = ($mode==='dark') ? 'dark' : 'light';
    // reference_url optional in AI
  }

  // Mirror title -> category
  $category = $title;
  $type = 'AILANDER';
  $status = 'DRAFT';

  $stmt = $db->prepare("
    INSERT INTO campaigns
      (title, category, brand, country, keyword, mode, mode_type, fields_csv, reference_url, domain_name, relative_dir,
       type, status, email)
    VALUES
      (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
  ");
  $stmt->bind_param(
    "ssssssssssssss",
    $title, $category, $brand, $country, $keywords, $mode, $mode_type, $fields_csv, $reference_url, $domain_name, $relative_dir,
    $type, $status, $email
  );
  $stmt->execute(); $stmt->close();

  header("Location: ?email=".urlencode($email)); exit;
}

function view_edit(mysqli $db, string $email){
  $id = (int)($_GET['id'] ?? 0);
  $stmt = $db->prepare("SELECT * FROM campaigns WHERE id=? AND type='AILANDER' AND email=?");
  $stmt->bind_param("is", $id, $email); $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if(!$row){ http_response_code(404); die("Not found for this email."); }

  $isLive = strtoupper($row['status'] ?? '') === 'LIVE';
  $currentURL = $row['url'] ?? '';
  $appendedExample = $currentURL ? $currentURL.(strpos($currentURL,'?')!==false?'&':'?').'fb_pixelid=YOUR_PIXEL_ID&spread_id=YOUR_SHEET_ID' : '';

  // Assume defaults if DB missing
  $currModeType = strtoupper($row['mode_type'] ?? '');
  if ($currModeType === '') $currModeType = 'AI';
  $currRelDir   = ($currModeType === 'DIRECT')
    ? (($row['relative_dir'] ?? '') ?: 'RELATIVE')
    : '';

  render_header("Edit #$id", $email);
  echo '<div class="d-flex justify-content-between align-items-center mb-2">
          <h3 class="mb-0">Edit Lander #'.(int)$id.'</h3>'.back_link($email).'
        </div>';

  echo '<form method="POST" action="?action=update&email='.urlencode($email).'" class="row g-3">
    <input type="hidden" name="id" value="'.(int)$id.'">

    <div class="col-md-6">
      <label class="form-label">Title*</label>
      <input class="form-control" name="title" value="'.h($row['title'] ?? '').'" required>
    </div>

    <div class="col-md-3">
      <label class="form-label">Mode Type*</label>
      <select class="form-select" name="mode_type" id="mode_type_edit">
        <option value="AI" '.($currModeType==='AI'?'selected':'').'>AI</option>
        <option value="DIRECT" '.($currModeType==='DIRECT'?'selected':'').'>DIRECT</option>
      </select>
    </div>

    <div class="col-md-3">
      <label class="form-label">Domain Name*</label>
      <select class="form-select" name="domain_name" required>'.domain_options($row['domain_name'] ?? 'serviceclic.com').'</select>
    </div>

    <div class="col-md-6">
      <label class="form-label" id="ref_url_label_edit">Reference URL '.($currModeType==='DIRECT'?'*':'(optional)').'</label>
      <input class="form-control" type="url" name="reference_url" id="reference_url_edit" value="'.h($row['reference_url'] ?? '').'" placeholder="https://..." '.($currModeType==='DIRECT'?'required':'').'>
    </div>

    <!-- AI-only group on EDIT -->
    <div class="col-12 '.($currModeType==='DIRECT'?'d-none':'').'" id="ai_group_edit">
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Brand*</label>
          <input class="form-control" name="brand" value="'.h($row['brand'] ?? '').'">
        </div>
        <div class="col-md-6">
          <label class="form-label">Country*</label>
          <select class="form-select" name="country">'.country_options($row['country'] ?? 'India').'</select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Keywords* <span class="text-xs text-secondary">(comma-separated)</span></label>
          <input class="form-control" name="keywords" value="'.h($row['keyword'] ?? '').'">
        </div>
        <div class="col-md-3">
          <label class="form-label">Mode*</label>
          <select class="form-select" name="mode">
            <option value="light" '.(($row['mode'] ?? 'light')==='light'?'selected':'').'>Light</option>
            <option value="dark"  '.(($row['mode'] ?? 'light')==='dark'?'selected':'').'>Dark</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Fields (CSV)*</label>
          <input class="form-control" name="fields_csv" value="'.h($row['fields_csv'] ?? '').'">
        </div>
      </div>
    </div>

    <!-- DIRECT-only group on EDIT -->
    <div class="col-12 '.($currModeType==='DIRECT'?'':'d-none').'" id="direct_group_edit">
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Relative Dir (DIRECT only)</label>
          <select class="form-select" name="relative_dir" id="relative_dir_edit">
            '.relative_dir_options($currRelDir ?: 'RELATIVE').'
          </select>
        </div>
      </div>
    </div>

    <!-- URL field (hidden in DIRECT) -->
    <div class="col-md-6 '.($currModeType==='DIRECT'?'d-none':'').'" id="url_group_edit">
      <label class="form-label">URL (used by Editor fetch)</label>
      <input class="form-control" type="url" name="url" value="'.h($row['url'] ?? '').'" placeholder="https://...">
      <div class="form-text">The editor fetches HTML from this URL when status is LIVE.</div>
    </div>';

  if ($isLive) {
    echo '<div class="col-md-12 d-flex align-items-end">
            <button type="button" class="btn btn-outline-info" data-bs-toggle="modal" data-bs-target="#fetchHelpModal">
              Fetch URL Help
            </button>
          </div>';
  }

  echo '<div class="col-12">
      <button class="btn btn-success">Save Changes</button>
      <span class="ms-2 text-muted text-xs">Saving sets status to <strong>DRAFT</strong>. AI content will be refetched now.</span>
      '.back_link($email).'
    </div>
  </form>

  <script>
    // Toggle groups on Edit + reference_url requirement/label
    const modeTypeEdit = document.getElementById("mode_type_edit");
    const aiGroupEdit  = document.getElementById("ai_group_edit");
    const dirGroupEdit = document.getElementById("direct_group_edit");
    const urlGroupEdit = document.getElementById("url_group_edit");
    const refUrlInputE = document.getElementById("reference_url_edit");
    const refUrlLabelE = document.getElementById("ref_url_label_edit");

    function updateEditGroups(){
      if (!modeTypeEdit) return;
      const isDirect = modeTypeEdit.value === "DIRECT";
      aiGroupEdit?.classList.toggle("d-none", isDirect);
      dirGroupEdit?.classList.toggle("d-none", !isDirect);
      urlGroupEdit?.classList.toggle("d-none", isDirect);

      // Required flags for AI-only fields
      aiGroupEdit?.querySelectorAll("input,select").forEach(el => {
        if (["brand","country","keywords","mode","fields_csv"].includes(el.name)) {
          el.required = !isDirect;
        }
      });

      // Reference URL requirement + label
      if (refUrlInputE && refUrlLabelE) {
        refUrlInputE.required = isDirect;
        refUrlLabelE.textContent = isDirect ? "Reference URL*" : "Reference URL (optional)";
      }
    }
    modeTypeEdit?.addEventListener("change", updateEditGroups);
  </script>';

  if ($isLive) {
    echo '<div class="modal fade" id="fetchHelpModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Fetch URL Help</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div class="mb-2"><strong>Current URL:</strong></div>
            <div class="p-2 border rounded bg-light"><code>'.h($currentURL ?: '— not set —').'</code></div>
            <div class="mt-3 mb-2"><strong>Use with tracking &amp; sheet:</strong></div>
            <div class="p-2 border rounded bg-light"><code>'.h($appendedExample ?: '— URL not set —').'</code></div>
            <ol class="my-3">
              <li>Use the appended URL to include <code>fb_pixelid</code> and <code>spread_id</code>.</li>
              <li>Share the Google Sheet with edit access to:<br>
                <div class="mt-2 p-2 border rounded bg-light">
                  <code>headerbidding@massive-carrier-175614.iam.gserviceaccount.com</code>
                </div>
                so lead data can be pushed automatically.
              </li>
            </ol>
          </div>
          <div class="modal-footer">
            <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          </div>
        </div>
      </div>
    </div>';
  }

  render_footer();
}

function do_update(mysqli $db, string $email){
  $id = (int)($_POST['id'] ?? 0);
  if(!$id){ http_response_code(400); die("Missing id."); }

  // Load current row to preserve hidden fields on DIRECT
  $stmt = $db->prepare("SELECT * FROM campaigns WHERE id=? AND type='AILANDER' AND email=?");
  $stmt->bind_param("is", $id, $email); $stmt->execute();
  $cur = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if(!$cur){ http_response_code(404); die("Not found for this email."); }

  // Incoming basics
  $title = trim($_POST['title'] ?? $cur['title'] ?? '');
  $domain_name = trim($_POST['domain_name'] ?? $cur['domain_name'] ?? '');
  $reference_url = trim($_POST['reference_url'] ?? $cur['reference_url'] ?? '');
  $mode_type = strtoupper(trim($_POST['mode_type'] ?? ($cur['mode_type'] ?? '')));
  if ($mode_type === '') $mode_type = 'AI'; // assume AI if missing

  // Fields possibly hidden on DIRECT
  $brand = trim($_POST['brand'] ?? $cur['brand'] ?? '');
  $country = trim($_POST['country'] ?? $cur['country'] ?? '');
  $keywords = trim($_POST['keywords'] ?? $cur['keyword'] ?? '');
  $mode = $_POST['mode'] ?? ($cur['mode'] ?? 'light');
  $fields_csv = trim($_POST['fields_csv'] ?? $cur['fields_csv'] ?? '');
  $url = trim($_POST['url'] ?? $cur['url'] ?? '');
  $relative_dir = trim($_POST['relative_dir'] ?? ($cur['relative_dir'] ?? ''));

  if ($mode_type === 'DIRECT') {
    if (!$title || !$domain_name) { http_response_code(400); die("Title and Domain Name are required for DIRECT."); }
    if ($reference_url === '') { http_response_code(400); die("Reference URL is required for DIRECT."); }
    $relative_dir = ($relative_dir === 'HOMEPAGE') ? 'HOMEPAGE' : 'RELATIVE';
  } else { // AI
    if (!$title || !$domain_name || !$brand || !$country || !$keywords || !$fields_csv) {
      http_response_code(400); die("Missing required fields for AI mode.");
    }
    $relative_dir = ''; // not used
    $mode = ($mode==='dark') ? 'dark' : 'light';
    // reference_url optional in AI
  }

  // Mirror title -> category
  $category = $title;
  // Force status to DRAFT on any edit
  $forcedStatus = 'DRAFT';

  $stmt = $db->prepare("
    UPDATE campaigns
       SET title=?, category=?, brand=?, country=?, keyword=?, mode=?, mode_type=?, fields_csv=?, reference_url=?, url=?, domain_name=?, relative_dir=?, status=?
     WHERE id=? AND type='AILANDER' AND email=?
  ");
  $stmt->bind_param(
    "sssssssssssssis",
    $title, $category, $brand, $country, $keywords, $mode, $mode_type, $fields_csv, $reference_url, $url, $domain_name, $relative_dir, $forcedStatus,
    $id, $email
  );
  $stmt->execute(); $stmt->close();

  $msg = "Saved. Status set to DRAFT. AI content will be refetched now.";
  header("Location: ?email=".urlencode($email)."&msg=".urlencode($msg)); exit;
}

function do_delete(mysqli $db, string $email){
  $id = (int)($_POST['id'] ?? 0);
  if($id){
    $stmt = $db->prepare("DELETE FROM campaigns WHERE id=? AND type='AILANDER' AND email=?");
    $stmt->bind_param("is", $id, $email);
    $stmt->execute();
    $stmt->close();
  }
  header("Location: ?email=".urlencode($email)); exit;
}

function view_editor(mysqli $db, string $email){
  $id = (int)($_GET['id'] ?? 0);
  $stmt = $db->prepare("SELECT id,title,url,status FROM campaigns WHERE id=? AND type='AILANDER' AND email=?");
  $stmt->bind_param("is", $id, $email); $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if(!$row){ http_response_code(404); die("Not found for this email."); }
  if(empty($row['url']) || strtoupper($row['status'])!=='LIVE'){
    http_response_code(403);
    render_header("Editor unavailable", $email);
    echo '<div class="d-flex justify-content-between align-items-center mb-2">'.back_link($email).'</div>';
    echo '<div class="alert alert-warning"><strong>Editor unavailable.</strong> Requires non-empty <code>URL</code> and <strong>status=LIVE</strong>.</div>';
    render_footer(); return;
  }

  $content = fetch_html($row['url']);
  $currentURL = $row['url'];
  $appendedExample = $currentURL.(strpos($currentURL,'?')!==false?'&':'?').'fb_pixelid=YOUR_PIXEL_ID&spread_id=YOUR_SHEET_ID';

  render_header("Editor #".$row['id'], $email);
  echo '<script src="https://cdn.jsdelivr.net/npm/ace-builds@1.32.0/src-min/ace.js"></script>
  <style>
    .split{display:flex;gap:12px;height:75vh}
    #editor{flex:1;border:1px solid #dee2e6;border-radius:12px}
    #previewWrap{flex:1;border:1px solid #dee2e6;border-radius:12px;overflow:hidden;background:#fff}
    #preview{width:100%;height:100%;border:0;background:#fff}
  </style>';

  echo '<div class="d-flex justify-content-between align-items-center mb-2">
          <div class="d-flex gap-2">
            '.back_link($email).'
            <button class="btn btn-outline-info" type="button" data-bs-toggle="modal" data-bs-target="#fetchHelpModal">
              Fetch URL Help
            </button>
          </div>
          <span class="text-muted">Editing Lander #'.(int)$row['id'].'</span>
        </div>';

  echo '<form method="POST" action="?action=savehtml&email='.urlencode($email).'&id='.(int)$row['id'].'" id="editForm">
    <textarea name="html" id="html" hidden></textarea>

    <div class="split mb-3">
      <div id="editor">'.h($content).'</div>
      <div id="previewWrap"><iframe id="preview"></iframe></div>
    </div>

    <div class="d-flex gap-2">
      <button class="btn btn-success">💾 Save</button>
    </div>
  </form>

  <div class="modal fade" id="fetchHelpModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Fetch URL Help</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="mb-2"><strong>Current URL:</strong></div>
          <div class="p-2 border rounded bg-light mb-3"><code>'.h($currentURL).'</code></div>
          <div class="mb-2"><strong>Use with tracking &amp; sheet:</strong></div>
          <div class="p-2 border rounded bg-light mb-3"><code>'.h($appendedExample).'</code></div>
          <ol class="mb-0">
            <li>Use the appended URL to include <code>fb_pixelid</code> and <code>spread_id</code>.</li>
            <li>Share the Google Sheet with edit access to <code>headerbidding@massive-carrier-175614.iam.gserviceaccount.com</code> so lead data can be pushed automatically.</li>
          </ol>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    const editor = ace.edit("editor");
    editor.setTheme("ace/theme/monokai");
    editor.session.setMode("ace/mode/html");
    editor.session.setUseWrapMode(true);

    const iframe = document.getElementById("preview");
    function refreshPreview(){
      const html = editor.getValue();
      const blob = new Blob([html], {type: "text/html"});
      const url = URL.createObjectURL(blob);
      iframe.src = url;
      setTimeout(()=>URL.revokeObjectURL(url), 1000);
    }
    editor.session.on("change", refreshPreview);
    refreshPreview();

    document.getElementById("editForm").addEventListener("submit", function(){
      document.getElementById("html").value = editor.getValue();
    });
  </script>';

  render_footer();
}


function do_savehtml(mysqli $db, string $email, string $endpointBase){
  $id = (int)($_GET['id'] ?? 0);
  $html = $_POST['html'] ?? '';
  if(!$id){ http_response_code(400); die("Missing campaign id"); }

  // Verify ownership and load mode flags
  $chk = $db->prepare("SELECT id, mode_type, relative_dir FROM campaigns WHERE id=? AND type='AILANDER' AND email=?");
  $chk->bind_param("is", $id, $email);
  $chk->execute();
  $exists = $chk->get_result()->fetch_assoc();
  $chk->close();
  if(!$exists){ http_response_code(404); die("Not found for this email."); }

  // Always send mode_type; default to AI if missing/invalid
  $db_mode_type = strtoupper(trim($exists['mode_type'] ?? ''));
  if ($db_mode_type !== 'AI' && $db_mode_type !== 'DIRECT') {
    $db_mode_type = 'AI';
  }
  $db_relative_dir = trim($exists['relative_dir'] ?? '');

  // Build endpoint
  $endpoint = $endpointBase . "?id=" . $id . "&mode_type=" . urlencode($db_mode_type);
  if ($db_mode_type === 'DIRECT' && $db_relative_dir !== '') {
    $endpoint .= "&relative_dir=" . urlencode($db_relative_dir);
  }

  // POST html to endpoint
  $ch = curl_init($endpoint);
  curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => ['html' => $html],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_SSL_VERIFYPEER => true,
  ]);
  $response = curl_exec($ch);
  curl_close($ch);

  header("Location: ?email=".urlencode($email)); exit;
}

function fetch_html($u){
  $ch = curl_init($u);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_USERAGENT => 'AILANDER/1.0',
    CURLOPT_SSL_VERIFYPEER => true,
  ]);
  $out = curl_exec($ch);
  if($out === false){ $out = ""; }
  curl_close($ch);
  return $out;
}

