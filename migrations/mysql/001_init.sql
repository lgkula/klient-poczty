-- Stan każdego sprawdzanego folderu (punkt odniesienia dla "nowych" wiadomości).
CREATE TABLE folder_state (
    mailbox_key     VARCHAR(64)     NOT NULL,
    folder          VARCHAR(255)    NOT NULL,
    uidvalidity     BIGINT UNSIGNED NOT NULL,
    last_uid        BIGINT UNSIGNED NOT NULL,
    initialized_at  DATETIME        NOT NULL,
    updated_at      DATETIME        NOT NULL,
    PRIMARY KEY (mailbox_key, folder)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bieżący stan skrzynki: ostatnie sprawdzenie, błędy, ostatnie powiadomienie.
CREATE TABLE mailbox_status (
    mailbox_key              VARCHAR(64) NOT NULL PRIMARY KEY,
    last_checked_at          DATETIME    NULL,
    last_status              VARCHAR(16) NULL,
    error_since              DATETIME    NULL,
    last_error_message       TEXT        NULL,
    last_error_alert_at      DATETIME    NULL,
    last_notification_at     DATETIME    NULL,
    last_notification_count  INT         NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wysłane (lub nieudane) powiadomienia e-mail.
CREATE TABLE notifications (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    kind           VARCHAR(16)  NOT NULL,          -- new_mail | error | recovered
    group_key      VARCHAR(80)  NULL,              -- nazwa grupy albo NULL dla osobnego
    recipient      VARCHAR(255) NOT NULL,
    subject        VARCHAR(500) NOT NULL,
    message_count  INT          NOT NULL DEFAULT 0,
    created_at     DATETIME     NOT NULL,
    status         VARCHAR(16)  NOT NULL,          -- sent | failed
    error_message  TEXT         NULL,
    INDEX idx_notifications_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historia sprawdzeń skrzynek.
CREATE TABLE check_runs (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mailbox_key      VARCHAR(64)  NOT NULL,
    trigger_type     VARCHAR(16)  NOT NULL,        -- scheduled | manual
    slot_at          DATETIME     NULL,            -- zaplanowany termin (UTC); NULL dla ręcznych
    started_at       DATETIME     NOT NULL,
    finished_at      DATETIME     NULL,
    status           VARCHAR(16)  NOT NULL,        -- running | ok | baseline | error
    new_count        INT          NOT NULL DEFAULT 0,
    notification_id  INT UNSIGNED NULL,
    error_message    TEXT         NULL,
    UNIQUE KEY uq_check_runs_slot (mailbox_key, slot_at),
    INDEX idx_check_runs_mailbox (mailbox_key, started_at),
    CONSTRAINT fk_check_runs_notification FOREIGN KEY (notification_id) REFERENCES notifications (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nagłówki nowych wiadomości znalezionych w danym sprawdzeniu.
CREATE TABLE run_messages (
    id            INT UNSIGNED    NOT NULL AUTO_INCREMENT PRIMARY KEY,
    run_id        INT UNSIGNED    NOT NULL,
    folder        VARCHAR(255)    NOT NULL,
    is_spam       TINYINT(1)      NOT NULL DEFAULT 0,
    uid           BIGINT UNSIGNED NOT NULL,
    from_name     VARCHAR(255)    NULL,
    from_address  VARCHAR(255)    NULL,
    subject       TEXT            NULL,
    message_date  DATETIME        NULL,
    INDEX idx_run_messages_run (run_id),
    CONSTRAINT fk_run_messages_run FOREIGN KEY (run_id) REFERENCES check_runs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
