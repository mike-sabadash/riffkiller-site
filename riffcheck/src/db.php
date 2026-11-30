<?php
declare(strict_types=1);

function rc_db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = rc_ensure_dir(rc_storage());
    $pdo = new PDO('sqlite:' . $dir . '/riffcheck.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000;');
    $pdo->exec((string)file_get_contents(RC_ROOT . '/database/schema.sql'));
    rc_migrate($pdo);
    rc_seed($pdo);
    return $pdo;
}

/** Columns added after launch (schema.sql only creates missing tables). */
function rc_migrate(PDO $pdo): void
{
    $add = [
        'customers' => ['marketing_opt_in_at' => 'TEXT'],
        'orders' => ['reminder_sent_at' => 'TEXT'],
    ];
    foreach ($add as $table => $cols) {
        $have = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach ($cols as $col => $type) {
            if (!in_array($col, $have, true)) $pdo->exec("ALTER TABLE $table ADD COLUMN $col $type");
        }
    }
}

const RC_SEED_VERSION = 4;

/**
 * Catalog seed. Adds missing riffs and fills blank difficulty for matching catalog passages when the seed version grows.
 * Order of the seed file = order in the list (bands appear in that order).
 */
function rc_seed(PDO $pdo): void
{
    $v = $pdo->query("SELECT value FROM settings WHERE key = 'seed_version'")->fetchColumn();
    if ((int)$v >= RC_SEED_VERSION) return;
    $seed = json_decode((string)file_get_contents(RC_ROOT . '/database/seeds/riffs.json'), true) ?: [];
    $st = $pdo->prepare('INSERT OR IGNORE INTO riffs (slug, artist, title, section, reference_url, difficulty, is_available, sort, created_at, updated_at)
                         VALUES (?,?,?,?,?,?,?,?,?,?)');
    $sort = $pdo->prepare('UPDATE riffs SET sort = ? WHERE slug = ?');
    $difficulty = $pdo->prepare("UPDATE riffs SET difficulty = ? WHERE slug = ? AND artist = ? AND title = ? AND section = ? AND difficulty = ''");
    foreach ($seed as $i => $r) {
        $st->execute([$r['slug'], $r['artist'], $r['title'], $r['section'] ?? '', $r['reference_url'] ?? '',
            $r['difficulty'] ?? '', (int)($r['is_available'] ?? 1), ($i + 1) * 10, rc_now(), rc_now()]);
        $sort->execute([($i + 1) * 10, $r['slug']]);
        if (!empty($r['difficulty'])) {
            $difficulty->execute([$r['difficulty'], $r['slug'], $r['artist'], $r['title'], $r['section'] ?? '']);
        }
    }
    $pdo->prepare("INSERT INTO settings(key, value) VALUES ('seed_version', ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value")->execute([(string)RC_SEED_VERSION]);
}

function rc_one(string $sql, array $args = []): ?array
{
    $st = rc_db()->prepare($sql);
    $st->execute($args);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

function rc_all(string $sql, array $args = []): array
{
    $st = rc_db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function rc_exec(string $sql, array $args = []): int
{
    $st = rc_db()->prepare($sql);
    $st->execute($args);
    return $st->rowCount();
}

function rc_tx(callable $fn)
{
    // BEGIN IMMEDIATE takes the write lock up front (no lost updates between concurrent webhooks).
    // PDO does not see a transaction opened with exec('BEGIN'), so nesting is tracked here.
    static $depth = 0;
    $pdo = rc_db();
    if ($depth > 0) { $depth++; try { return $fn(); } finally { $depth--; } }
    $pdo->exec('BEGIN IMMEDIATE');
    $depth = 1;
    try {
        $r = $fn();
        $pdo->exec('COMMIT');
        return $r;
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    } finally {
        $depth = 0;
    }
}
