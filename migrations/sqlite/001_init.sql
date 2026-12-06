CREATE TABLE folder_state (
    mailbox_key     TEXT    NOT NULL,
    folder          TEXT    NOT NULL,
    uidvalidity     INTEGER NOT NULL,
    last_uid        INTEGER NOT NULL,
    initialized_at  TEXT    NOT NULL,
    updated_at      TEXT    NOT NULL,
    PRIMARY KEY (mailbox_key, folder)
);

CREATE TABLE mailbox_status (
    mailbox_key              TEXT NOT NULL PRIMARY KEY,
    last_checked_at          TEXT NULL,
    last_status              TEXT NULL,
    error_since              TEXT NULL,
    last_error_message       TEXT NULL,
    last_error_alert_at      TEXT NULL,
    last_notification_at     TEXT NULL,
    last_notification_count  INTEGER NULL
);

CREATE TABLE notifications (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    kind           TEXT    NOT NULL,
    group_key      TEXT    NULL,
    recipient      TEXT    NOT NULL,
    subject        TEXT    NOT NULL,
    message_count  INTEGER NOT NULL DEFAULT 0,
    created_at     TEXT    NOT NULL,
    status         TEXT    NOT NULL,
    error_message  TEXT    NULL
);
CREATE INDEX idx_notifications_created ON notifications (created_at);

CREATE TABLE check_runs (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    mailbox_key      TEXT    NOT NULL,
    trigger_type     TEXT    NOT NULL,
    slot_at          TEXT    NULL,
    started_at       TEXT    NOT NULL,
    finished_at      TEXT    NULL,
    status           TEXT    NOT NULL,
    new_count        INTEGER NOT NULL DEFAULT 0,
    notification_id  INTEGER NULL REFERENCES notifications (id) ON DELETE SET NULL,
    error_message    TEXT    NULL,
    UNIQUE (mailbox_key, slot_at)
);
CREATE INDEX idx_check_runs_mailbox ON check_runs (mailbox_key, started_at);

CREATE TABLE run_messages (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    run_id        INTEGER NOT NULL REFERENCES check_runs (id) ON DELETE CASCADE,
    folder        TEXT    NOT NULL,
    is_spam       INTEGER NOT NULL DEFAULT 0,
    uid           INTEGER NOT NULL,
    from_name     TEXT    NULL,
    from_address  TEXT    NULL,
    subject       TEXT    NULL,
    message_date  TEXT    NULL
);
CREATE INDEX idx_run_messages_run ON run_messages (run_id);
