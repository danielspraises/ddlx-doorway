<?php
declare(strict_types=1);

// Upgrades an existing install when a new release changes the database. Runs once, automatically, on the first
// request after the new files are uploaded. Every step checks before it changes anything, so it is safe to repeat.
// A fresh install already has the latest tables (schema.sql) and is stamped with SCHEMA_VERSION.

const SCHEMA_VERSION = 19;

function column_exists(Db $db, string $table, string $column): bool
{
    try {
        $db->val("SELECT $column FROM $table LIMIT 1");
        return true;
    } catch (Throwable) {
        return false;
    }
}

function table_exists(Db $db, string $table): bool
{
    try {
        $db->val("SELECT 1 FROM $table LIMIT 1");
        return true;
    } catch (Throwable) {
        return false;
    }
}

function migration_steps(): array
{
    $engine = fn (Db $db) => $db->driver === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    return [
        1 => function (Db $db) use ($engine) {
            if (!column_exists($db, 'categories', 'commission_percent')) $db->exec('ALTER TABLE categories ADD COLUMN commission_percent DECIMAL(5,2) NULL');
            if (!table_exists($db, 'audit_log')) {
                $db->exec('CREATE TABLE audit_log (id CHAR(36) NOT NULL PRIMARY KEY, actor_id CHAR(36) NULL, actor_email VARCHAR(190) NOT NULL DEFAULT \'\', action VARCHAR(60) NOT NULL, summary VARCHAR(400) NOT NULL DEFAULT \'\', target_id CHAR(36) NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE INDEX audit_created_idx ON audit_log (created_at)');
            }
        },
        2 => function (Db $db) use ($engine) {
            foreach (['totp_secret VARCHAR(64) NULL', 'totp_enabled TINYINT NOT NULL DEFAULT 0', 'totp_last_step BIGINT NOT NULL DEFAULT 0', 'totp_recovery TEXT NULL'] as $def) {
                if (!column_exists($db, 'users', explode(' ', $def)[0])) $db->exec('ALTER TABLE users ADD COLUMN ' . $def);
            }
            if (!table_exists($db, 'login_challenges')) {
                $db->exec('CREATE TABLE login_challenges (token_hash CHAR(64) NOT NULL PRIMARY KEY, user_id CHAR(36) NOT NULL, tries INT NOT NULL DEFAULT 0, expires_at DATETIME(3) NOT NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
            }
        },
        3 => function (Db $db) use ($engine) {
            if (!table_exists($db, 'broadcasts')) $db->exec('CREATE TABLE broadcasts (id CHAR(36) NOT NULL PRIMARY KEY, subject VARCHAR(160) NOT NULL, body TEXT NOT NULL, audience VARCHAR(20) NOT NULL, recipients INT NOT NULL DEFAULT 0, allow_reply TINYINT NOT NULL DEFAULT 1, sent_by CHAR(36) NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
            if (!table_exists($db, 'threads')) {
                $db->exec('CREATE TABLE threads (id CHAR(36) NOT NULL PRIMARY KEY, seller_id CHAR(36) NOT NULL, subject VARCHAR(160) NOT NULL, broadcast_id CHAR(36) NULL, allow_reply TINYINT NOT NULL DEFAULT 1, status VARCHAR(10) NOT NULL DEFAULT \'open\', team_unread TINYINT NOT NULL DEFAULT 0, seller_unread TINYINT NOT NULL DEFAULT 0, last_message_at DATETIME(3) NOT NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE INDEX threads_seller_idx ON threads (seller_id, last_message_at)');
                $db->exec('CREATE INDEX threads_last_idx ON threads (last_message_at)');
            }
            if (!table_exists($db, 'messages')) {
                $db->exec('CREATE TABLE messages (id CHAR(36) NOT NULL PRIMARY KEY, thread_id CHAR(36) NOT NULL, sender_id CHAR(36) NULL, side VARCHAR(10) NOT NULL, body TEXT NOT NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE INDEX messages_thread_idx ON messages (thread_id, created_at)');
            }
        },
        4 => function (Db $db) use ($engine) {
            if (!table_exists($db, 'assistant_messages')) {
                $db->exec('CREATE TABLE assistant_messages (id CHAR(36) NOT NULL PRIMARY KEY, user_id CHAR(36) NOT NULL, role VARCHAR(10) NOT NULL, body TEXT NOT NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE INDEX assistant_user_idx ON assistant_messages (user_id, created_at)');
            }
        },
        5 => function (Db $db) use ($engine) {
            if (!column_exists($db, 'products', 'rating_avg')) $db->exec('ALTER TABLE products ADD COLUMN rating_avg DECIMAL(3,2) NULL');
            if (!column_exists($db, 'products', 'rating_count')) $db->exec('ALTER TABLE products ADD COLUMN rating_count INT NOT NULL DEFAULT 0');
            if (!table_exists($db, 'seller_levels')) {
                $db->exec('CREATE TABLE seller_levels (seller_id CHAR(36) NOT NULL PRIMARY KEY, auto_level VARCHAR(12) NOT NULL DEFAULT \'starter\', override_level VARCHAR(12) NULL, override_note VARCHAR(250) NOT NULL DEFAULT \'\', metrics TEXT NULL, computed_at DATETIME(3) NOT NULL, changed_at DATETIME(3) NOT NULL)' . $engine($db));
            }
            if (!table_exists($db, 'coupons')) {
                $db->exec('CREATE TABLE coupons (id CHAR(36) NOT NULL PRIMARY KEY, seller_id CHAR(36) NOT NULL, code VARCHAR(30) NOT NULL, kind VARCHAR(10) NOT NULL, amount DECIMAL(12,2) NOT NULL, currency VARCHAR(3) NOT NULL DEFAULT \'NGN\', scope VARCHAR(10) NOT NULL DEFAULT \'all\', product_ids TEXT NULL, min_spend DECIMAL(12,2) NULL, usage_limit INT NULL, one_per_customer TINYINT NOT NULL DEFAULT 1, starts_at DATETIME(3) NULL, ends_at DATETIME(3) NULL, active TINYINT NOT NULL DEFAULT 1, admin_disabled TINYINT NOT NULL DEFAULT 0, used_count INT NOT NULL DEFAULT 0, discount_total DECIMAL(14,2) NOT NULL DEFAULT 0, sync_status VARCHAR(10) NOT NULL DEFAULT \'pending\', sync_note VARCHAR(250) NOT NULL DEFAULT \'\', created_at DATETIME(3) NOT NULL, updated_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE UNIQUE INDEX coupons_code_unique ON coupons (code)');
                $db->exec('CREATE INDEX coupons_seller_idx ON coupons (seller_id, created_at)');
            }
        },
        9 => function (Db $db) use ($engine) {
            if (!table_exists($db, 'push_devices')) {
                $db->exec("CREATE TABLE push_devices (id CHAR(36) NOT NULL PRIMARY KEY, user_id CHAR(36) NOT NULL, token VARCHAR(255) NOT NULL, platform VARCHAR(10) NOT NULL DEFAULT 'android', created_at DATETIME(3) NOT NULL, last_seen_at DATETIME(3) NOT NULL, CONSTRAINT push_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE)" . $engine($db));
                $db->exec('CREATE UNIQUE INDEX push_devices_token_unique ON push_devices (token)');
                $db->exec('CREATE INDEX push_devices_user_idx ON push_devices (user_id)');
            }
        },
        8 => function (Db $db) {
            $cols = [['users', 'marketplace_user_id', 'INT NULL'], ['users', 'marketplace_name', 'VARCHAR(200) NULL'], ['users', 'marketplace_linked_at', 'DATETIME(3) NULL'],
                ['products', 'marketplace_product_id', 'INT NULL'], ['product_variations', 'marketplace_variation_id', 'INT NULL'], ['orders', 'history', 'TINYINT(1) NOT NULL DEFAULT 0']];
            foreach ($cols as [$t, $c, $def]) if (!column_exists($db, $t, $c)) $db->exec("ALTER TABLE $t ADD COLUMN $c $def");
            try { $db->exec('CREATE INDEX products_market_idx ON products (marketplace_product_id)'); } catch (Throwable) {}
            try { $db->exec('CREATE INDEX users_market_idx ON users (marketplace_user_id)'); } catch (Throwable) {}
        },
        7 => function (Db $db) use ($engine) {
            $cols = [['orders', 'payment_ref', "VARCHAR(100) NOT NULL DEFAULT ''"], ['orders', 'payment_method', "VARCHAR(40) NOT NULL DEFAULT ''"], ['bank_accounts', 'bank_code', 'VARCHAR(20) NULL'], ['bank_accounts', 'recipient_code', 'VARCHAR(60) NULL'],
                ['withdrawals', 'transfer_ref', 'VARCHAR(80) NULL'], ['withdrawals', 'transfer_code', 'VARCHAR(60) NULL'], ['withdrawals', 'transfer_attempts', 'INT NOT NULL DEFAULT 0']];
            foreach ($cols as [$t, $c, $def]) if (!column_exists($db, $t, $c)) $db->exec("ALTER TABLE $t ADD COLUMN $c $def");
            try { $db->exec('CREATE INDEX withdrawals_transfer_idx ON withdrawals (transfer_ref)'); } catch (Throwable) {}
            if (!table_exists($db, 'customer_refunds')) {
                $db->exec("CREATE TABLE customer_refunds (id CHAR(36) NOT NULL PRIMARY KEY, order_id CHAR(36) NOT NULL, currency CHAR(3) NOT NULL, amount DECIMAL(12,2) NOT NULL, status VARCHAR(10) NOT NULL DEFAULT 'to_pay', paystack_refund_id VARCHAR(60) NULL, note VARCHAR(500) NOT NULL DEFAULT '', decided_by CHAR(36) NULL, decided_at DATETIME(3) NULL, created_at DATETIME(3) NOT NULL, updated_at DATETIME(3) NOT NULL)" . $engine($db));
                $db->exec('CREATE INDEX customer_refunds_status_idx ON customer_refunds (status, created_at)');
                $db->exec('CREATE INDEX customer_refunds_order_idx ON customer_refunds (order_id)');
            }
        },
        6 => function (Db $db) {
            if (!column_exists($db, 'seller_levels', 'below_since')) $db->exec('ALTER TABLE seller_levels ADD COLUMN below_since DATETIME(3) NULL');
        },
        10 => function (Db $db) {
            foreach (["source VARCHAR(10) NOT NULL DEFAULT 'admin'", "kind VARCHAR(12) NOT NULL DEFAULT 'return'", 'respond_by DATETIME(3) NULL', 'photos TEXT NULL', 'frozen_from DATETIME(3) NULL'] as $def) {
                if (!column_exists($db, 'return_cases', explode(' ', $def)[0])) $db->exec('ALTER TABLE return_cases ADD COLUMN ' . $def);
            }
        },
        11 => function (Db $db) {
            foreach (['ship_by DATETIME(3) NULL', "return_carrier VARCHAR(80) NOT NULL DEFAULT ''", "return_tracking VARCHAR(100) NOT NULL DEFAULT ''", 'shipped_at DATETIME(3) NULL'] as $def) {
                if (!column_exists($db, 'return_cases', explode(' ', $def)[0])) $db->exec('ALTER TABLE return_cases ADD COLUMN ' . $def);
            }
        },
        12 => function (Db $db) {
            if (!column_exists($db, 'return_cases', 'pickup_order_id')) $db->exec('ALTER TABLE return_cases ADD COLUMN pickup_order_id VARCHAR(40) NULL');
        },
        13 => function (Db $db) use ($engine) {
            if (!column_exists($db, 'return_cases', 'ref')) $db->exec('ALTER TABLE return_cases ADD COLUMN ref VARCHAR(12) NULL');
            if (!column_exists($db, 'customer_refunds', 'case_id')) $db->exec('ALTER TABLE customer_refunds ADD COLUMN case_id CHAR(36) NULL');
            if (!column_exists($db, 'customer_refunds', 'reason')) $db->exec("ALTER TABLE customer_refunds ADD COLUMN reason VARCHAR(120) NOT NULL DEFAULT ''");
            if (!table_exists($db, 'return_events')) {
                $db->exec('CREATE TABLE return_events (id CHAR(36) NOT NULL PRIMARY KEY, case_id CHAR(36) NOT NULL, actor VARCHAR(10) NOT NULL, body VARCHAR(1000) NOT NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE INDEX return_events_case_idx ON return_events (case_id, created_at)');
            }
            $n = (int) setting('return_ref_seq', '0');
            foreach ($db->all('SELECT id FROM return_cases WHERE ref IS NULL ORDER BY created_at, id') as $r) {
                $n++;
                $db->exec('UPDATE return_cases SET ref = ? WHERE id = ?', ['RT-' . str_pad((string) $n, 6, '0', STR_PAD_LEFT), $r['id']]);
            }
            set_setting('return_ref_seq', (string) $n);
        },
        14 => function (Db $db) use ($engine) {
            if (!table_exists($db, 'assistant_chats')) {
                $db->exec('CREATE TABLE assistant_chats (id CHAR(36) NOT NULL PRIMARY KEY, user_id CHAR(36) NOT NULL, title VARCHAR(80) NOT NULL, created_at DATETIME(3) NOT NULL, updated_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE INDEX assistant_chats_user_idx ON assistant_chats (user_id, updated_at)');
            }
            if (!column_exists($db, 'assistant_messages', 'chat_id')) $db->exec('ALTER TABLE assistant_messages ADD COLUMN chat_id CHAR(36) NULL');
            // Earlier messages become one conversation per person.
            foreach ($db->all('SELECT user_id, MIN(created_at) AS first_at, MAX(created_at) AS last_at FROM assistant_messages WHERE chat_id IS NULL GROUP BY user_id') as $r) {
                $id = uuid();
                $db->insert('assistant_chats', ['id' => $id, 'user_id' => $r['user_id'], 'title' => 'Earlier conversation', 'created_at' => $r['first_at'], 'updated_at' => $r['last_at']]);
                $db->exec('UPDATE assistant_messages SET chat_id = ? WHERE user_id = ? AND chat_id IS NULL', [$id, $r['user_id']]);
            }
        },
        15 => function (Db $db) use ($engine) {
            if (!table_exists($db, 'terms_acceptances')) {
                $db->exec('CREATE TABLE terms_acceptances (id CHAR(36) NOT NULL PRIMARY KEY, user_id CHAR(36) NOT NULL, doc VARCHAR(30) NOT NULL, version INT NOT NULL, ip VARCHAR(45) NOT NULL DEFAULT \'\', created_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE INDEX terms_user_idx ON terms_acceptances (user_id, doc)');
            }
            if (!table_exists($db, 'seller_share')) {
                $db->exec('CREATE TABLE seller_share (seller_id CHAR(36) NOT NULL PRIMARY KEY, code VARCHAR(12) NOT NULL, store_url VARCHAR(500) NULL, scans INT NOT NULL DEFAULT 0, last_scan_at DATETIME(3) NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE UNIQUE INDEX seller_share_code_unique ON seller_share (code)');
            }
            if (!table_exists($db, 'promo_assets')) {
                $db->exec('CREATE TABLE promo_assets (id CHAR(36) NOT NULL PRIMARY KEY, title VARCHAR(120) NOT NULL, description VARCHAR(500) NOT NULL DEFAULT \'\', file VARCHAR(120) NOT NULL, mime VARCHAR(40) NOT NULL, bytes INT NOT NULL DEFAULT 0, audience LONGTEXT NOT NULL, active TINYINT NOT NULL DEFAULT 1, created_by CHAR(36) NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
            }
            if (!table_exists($db, 'promo_downloads')) {
                $db->exec('CREATE TABLE promo_downloads (id CHAR(36) NOT NULL PRIMARY KEY, asset_id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, created_at DATETIME(3) NOT NULL)' . $engine($db));
                $db->exec('CREATE INDEX promo_downloads_asset_idx ON promo_downloads (asset_id, user_id)');
            }
            if (!column_exists($db, 'seller_applications', 'referred_by')) $db->exec('ALTER TABLE seller_applications ADD COLUMN referred_by CHAR(36) NULL');
        },
        16 => function (Db $db) use ($engine) {
            if (!column_exists($db, 'seller_share', 'auto_url')) $db->exec('ALTER TABLE seller_share ADD COLUMN auto_url VARCHAR(500) NULL');
            if (!column_exists($db, 'seller_share', 'auto_at')) $db->exec('ALTER TABLE seller_share ADD COLUMN auto_at DATETIME(3) NULL');
        },
        17 => function (Db $db) use ($engine) {
            if (!table_exists($db, 'sale_campaigns')) {
                $db->exec("CREATE TABLE sale_campaigns (id CHAR(36) NOT NULL PRIMARY KEY, seller_id CHAR(36) NULL, parent_id CHAR(36) NULL, name VARCHAR(80) NOT NULL, note VARCHAR(300) NOT NULL DEFAULT '', starts_on CHAR(10) NOT NULL, ends_on CHAR(10) NOT NULL, rule VARCHAR(10) NOT NULL DEFAULT 'percent', value DECIMAL(12,2) NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL DEFAULT 'NGN', scope VARCHAR(10) NOT NULL DEFAULT 'all', product_ids TEXT NULL, prices TEXT NULL, min_discount DECIMAL(5,2) NULL, state VARCHAR(10) NOT NULL DEFAULT 'active', admin_blocked TINYINT NOT NULL DEFAULT 0, reminded_start TINYINT NOT NULL DEFAULT 0, notified_end TINYINT NOT NULL DEFAULT 0, created_at DATETIME(3) NOT NULL, updated_at DATETIME(3) NOT NULL)" . $engine($db));
                $db->exec('CREATE INDEX sale_campaigns_seller_idx ON sale_campaigns (seller_id, starts_on)');
                $db->exec('CREATE INDEX sale_campaigns_parent_idx ON sale_campaigns (parent_id)');
            }
        },
        18 => function (Db $db) {
            // Descriptions pulled from the marketplace were stored as raw HTML. Store them as clean text.
            foreach ($db->all('SELECT id, short_description, description, published_snapshot FROM products') as $r) {
                $sd = desc_clean((string) $r['short_description']); $d = desc_clean((string) $r['description']);
                $snap = $r['published_snapshot'];
                if ($snap) {
                    $j = jdec((string) $snap, null);
                    if (is_array($j)) { $j['short_description'] = desc_clean((string) ($j['short_description'] ?? '')); $j['description'] = desc_clean((string) ($j['description'] ?? '')); $snap = jenc($j); }
                }
                if ($sd !== (string) $r['short_description'] || $d !== (string) $r['description'] || $snap !== $r['published_snapshot']) $db->exec('UPDATE products SET short_description = ?, description = ?, published_snapshot = ? WHERE id = ?', [$sd, $d, $snap, $r['id']]);
            }
        },
        19 => function (Db $db) {
            // A seller can run more than one store. Each extra store is its own account row that points at its owner.
            if (!column_exists($db, 'users', 'owner_id')) {
                $db->exec('ALTER TABLE users ADD COLUMN owner_id CHAR(36) NULL');
                $db->exec('CREATE INDEX users_owner_idx ON users (owner_id)');
            }
        },
    ];
}

function migrate_if_needed(): void
{
    $db = db();
    $have = (int) setting('schema_version', 0);
    if ($have >= SCHEMA_VERSION) return;
    $steps = migration_steps(); ksort($steps);
    $failed = [];
    // Each step stands alone: one that fails (say a data clean-up) must never block the structural steps after it.
    foreach ($steps as $v => $step) {
        if ($v <= $have) continue;
        try {
            $step($db);
        } catch (Throwable $e) {
            $failed[] = $v;
            log_error('Upgrade step ' . $v . ' failed: ' . $e->getMessage());
        }
    }
    // Data clean-ups (18) are best effort and not retried on every request; anything else failing is retried next time.
    if (!array_diff($failed, [18])) {
        try { set_setting('schema_version', (string) SCHEMA_VERSION); } catch (Throwable $e) { log_error('Upgrade stamp failed: ' . $e->getMessage()); }
    }
}
