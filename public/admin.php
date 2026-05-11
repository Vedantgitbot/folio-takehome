<?php
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();
$error = null;

// --- Slug generator ---
function generate_slug(string $title): string {
    // Convert title to lowercase, replace spaces/special chars with hyphens
    $slug = strtolower(trim($title));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');

    // Add a short random suffix to avoid collisions (e.g. welcome-packet-k7x2)
    $suffix = substr(bin2hex(random_bytes(2)), 0, 4);
    return $slug . '-' . $suffix;
}

function unique_slug(string $title): string {
    $attempts = 0;
    do {
        $slug = generate_slug($title);
        $stmt = db()->prepare('SELECT id FROM documents WHERE slug = ?');
        $stmt->execute([$slug]);
        $exists = $stmt->fetch();
        $attempts++;
    } while ($exists && $attempts < 10);

    return $slug;
}

// --- Handle new document creation ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title      = trim($_POST['title'] ?? '');
    $body       = trim($_POST['body'] ?? '');
    $publish_at = trim($_POST['publish_at'] ?? '');

    if ($title === '' || $body === '') {
        $error = 'Title and body are required.';
    } else {
        $slug = unique_slug($title);

        // publish_at: store as-is if provided (datetime-local gives "YYYY-MM-DDTHH:MM")
        // Normalize to SQLite datetime format "YYYY-MM-DD HH:MM:SS"
        $publish_at_stored = null;
        if ($publish_at !== '') {
            $publish_at_stored = date('Y-m-d H:i:s', strtotime($publish_at));
        }

        $stmt = db()->prepare('
            INSERT INTO documents (title, body, created_by, slug, publish_at)
            VALUES (?, ?, ?, ?, ?)
        ');
        $stmt->execute([$title, $body, $staff['id'], $slug, $publish_at_stored]);
        $docId = (int) db()->lastInsertId();

        audit_log('create', 'document', $docId, [
            'title'      => $title,
            'slug'       => $slug,
            'publish_at' => $publish_at_stored,
        ]);

        header('Location: /admin.php?created=' . $docId);
        exit;
    }
}

// --- Search / list documents ---
$search = trim($_GET['q'] ?? '');
if ($search !== '') {
    $stmt = db()->prepare('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        WHERE d.title LIKE ?
        ORDER BY d.created_at DESC
    ');
    $stmt->execute(['%' . $search . '%']);
} else {
    $stmt = db()->query('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        ORDER BY d.created_at DESC
    ');
}
$docs = $stmt->fetchAll();

render_header('Admin', $staff);
?>
<h1 class="page-title">Admin</h1>
<p class="page-subtitle">Create documents and generate share links for recipients.</p>

<?php if (!empty($_GET['created'])): ?>
    <div class="banner banner-success">Document #<?= (int) $_GET['created'] ?> created.</div>
<?php endif ?>
<?php if ($error): ?>
    <div class="banner banner-error"><?= h($error) ?></div>
<?php endif ?>

<section class="card">
    <h2 class="card-title">New document</h2>
    <form method="post">
        <div class="form-field">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" required>
        </div>
        <div class="form-field">
            <label for="body">Body</label>
            <textarea id="body" name="body" required></textarea>
        </div>
        <div class="form-field">
            <label for="publish_at">Schedule publish (optional)</label>
            <input type="datetime-local" id="publish_at" name="publish_at">
            <small style="color:#888">Leave blank to publish immediately.</small>
        </div>
        <button type="submit" class="btn">Create document</button>
    </form>
</section>

<section class="card">
    <h2 class="card-title">Documents</h2>

    <!-- Search box -->
    <form method="get" style="margin-bottom:1rem">
        <div class="form-field" style="flex-direction:row;gap:.5rem;align-items:center">
            <input
                type="text"
                name="q"
                placeholder="Search by title…"
                value="<?= h($search) ?>"
                style="flex:1"
            >
            <button type="submit" class="btn">Search</button>
            <?php if ($search !== ''): ?>
                <a href="/admin.php" class="btn-link">Clear</a>
            <?php endif ?>
        </div>
    </form>

    <?php if (empty($docs)): ?>
        <p class="empty">
            <?= $search !== '' ? 'No documents match "' . h($search) . '".' : 'No documents yet.' ?>
        </p>
    <?php else: ?>
        <table class="data">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Slug</th>
                    <th>Title</th>
                    <th>Creator</th>
                    <th>Created</th>
                    <th>Publish at</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($docs as $d): ?>
                    <?php
                        $scheduled = !empty($d['publish_at']);
                        $pending   = $scheduled && $d['publish_at'] > date('Y-m-d H:i:s');
                    ?>
                    <tr>
                        <td class="id">#<?= (int) $d['id'] ?></td>
                        <td><code><?= h($d['slug'] ?? '—') ?></code></td>
                        <td><?= h($d['title']) ?></td>
                        <td><?= h($d['creator_name']) ?></td>
                        <td><?= h($d['created_at']) ?></td>
                        <td>
                            <?php if ($pending): ?>
                                <span style="color:#e67e22">⏰ <?= h($d['publish_at']) ?></span>
                            <?php elseif ($scheduled): ?>
                                <span style="color:#27ae60">✓ <?= h($d['publish_at']) ?></span>
                            <?php else: ?>
                                <span style="color:#aaa">now</span>
                            <?php endif ?>
                        </td>
                        <td><a href="/share.php?doc=<?= (int) $d['id'] ?>" class="btn-link">Create share →</a></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>

<?php render_footer(); ?>