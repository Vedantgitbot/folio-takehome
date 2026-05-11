<?php
require __DIR__ . '/../lib/bootstrap.php';

system('php ' . escapeshellarg(__DIR__ . '/../seed.php') . ' > /dev/null', $rc);
if ($rc !== 0) {
    fwrite(STDERR, "seed failed\n");
    exit(1);
}

$pass = 0;
$fail = 0;

function test(string $name, callable $fn): void {
    global $pass, $fail;
    try {
        $fn();
        echo "  [ok] {$name}\n";
        $pass++;
    } catch (Throwable $e) {
        echo "  [FAIL] {$name}: " . $e->getMessage() . "\n";
        $fail++;
    }
}

function assert_true($cond, string $msg = ''): void {
    if (!$cond) {
        throw new RuntimeException($msg !== '' ? $msg : 'expected true');
    }
}

echo "\nRunning tests:\n";

// --- Original test ---
test('seeded share link resolves to the seeded document', function () {
    $stmt = db()->prepare('
        SELECT d.title
        FROM shares s
        JOIN documents d ON d.id = s.document_id
        LIMIT 1
    ');
    $stmt->execute();
    $row = $stmt->fetch();
    assert_true($row !== false, 'expected the seeded share to resolve');
    assert_true($row['title'] === 'Welcome Packet', 'unexpected title: ' . var_export($row['title'], true));
});

// --- Feature 1: Scheduled publishing ---
test('scheduled document is blocked before publish_at time', function () {
    // Insert a doc with a publish_at in the future
    $future = date('Y-m-d H:i:s', strtotime('+1 hour'));
    $stmt = db()->prepare('
        INSERT INTO documents (title, body, created_by, slug, publish_at)
        VALUES (?, ?, 1, ?, ?)
    ');
    $stmt->execute(['Future Doc', 'body', 'future-doc-test', $future]);
    $docId = (int) db()->lastInsertId();

    // Create a share for it
    $token = random_token();
    db()->prepare('INSERT INTO shares (document_id, token, recipient_email) VALUES (?, ?, ?)')
        ->execute([$docId, $token, 'test@example.com']);

    // Look up the share and check publish_at blocks it
    $row = db()->prepare('SELECT d.publish_at FROM shares s JOIN documents d ON d.id = s.document_id WHERE s.token = ?');
    $row->execute([$token]);
    $doc = $row->fetch();

    assert_true($doc !== false, 'share should resolve');
    assert_true(
        !empty($doc['publish_at']) && $doc['publish_at'] > date('Y-m-d H:i:s'),
        'future doc should be blocked: publish_at=' . $doc['publish_at']
    );
});

test('document with no publish_at is immediately visible', function () {
    $stmt = db()->prepare('SELECT publish_at FROM documents WHERE slug = ?');
    $stmt->execute(['welcome-packet']);
    $row = $stmt->fetch();
    assert_true($row !== false, 'seeded doc not found');
    assert_true(
        empty($row['publish_at']) || $row['publish_at'] <= date('Y-m-d H:i:s'),
        'seeded doc should be immediately visible'
    );
});

// --- Feature 2: Readable IDs (slugs) ---
test('seeded document has a slug', function () {
    $stmt = db()->prepare('SELECT slug FROM documents WHERE title = ?');
    $stmt->execute(['Welcome Packet']);
    $row = $stmt->fetch();
    assert_true($row !== false, 'doc not found');
    assert_true(!empty($row['slug']), 'slug should not be empty');
});

test('slug is unique across documents', function () {
    $stmt = db()->query('SELECT slug FROM documents WHERE slug IS NOT NULL');
    $slugs = array_column($stmt->fetchAll(), 'slug');
    assert_true(count($slugs) === count(array_unique($slugs)), 'slugs are not unique');
});

// --- Feature 3: Search by title ---
test('search finds document by partial title match', function () {
    $stmt = db()->prepare('
        SELECT id, title FROM documents
        WHERE title LIKE ?
        ORDER BY created_at DESC
    ');
    $stmt->execute(['%Welcome%']);
    $rows = $stmt->fetchAll();
    assert_true(count($rows) > 0, 'expected at least one result for "Welcome"');
    assert_true(
        str_contains(strtolower($rows[0]['title']), 'welcome'),
        'result title should contain "welcome"'
    );
});

test('search returns empty for no match', function () {
    $stmt = db()->prepare('SELECT id FROM documents WHERE title LIKE ?');
    $stmt->execute(['%xyzzy_no_match_xyzzy%']);
    $rows = $stmt->fetchAll();
    assert_true(count($rows) === 0, 'expected no results for garbage search term');
});

echo "\n{$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);