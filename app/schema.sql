CREATE TABLE IF NOT EXISTS accounts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL UNIQUE,
    display_name VARCHAR(80) NOT NULL,
    role ENUM('admin','staff','user') NOT NULL,
    password_hash VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id INT UNSIGNED NOT NULL,
    agent_id INT UNSIGNED NULL,
    subject VARCHAR(120) NOT NULL,
    location VARCHAR(120) NULL,
    tasks JSON NULL,
    body TEXT NOT NULL,
    answer TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY(owner_id) REFERENCES accounts(id),
    FOREIGN KEY(agent_id) REFERENCES accounts(id),
    CHECK (answer IS NULL OR agent_id IS NOT NULL),
    INDEX (owner_id, updated_at),
    INDEX (agent_id, updated_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id INT UNSIGNED NOT NULL,
    operation VARCHAR(32) NOT NULL,
    ticket_id INT UNSIGNED NULL,
    outcome SMALLINT UNSIGNED NOT NULL,
    occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(actor_id) REFERENCES accounts(id),
    INDEX(actor_id, id)
) ENGINE=InnoDB;
