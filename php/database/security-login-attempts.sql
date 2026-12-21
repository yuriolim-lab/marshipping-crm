CREATE TABLE IF NOT EXISTS security_login_attempts (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 email VARCHAR(254) NOT NULL,
 ip_address VARCHAR(45) NOT NULL,
 attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 KEY idx_login_attempts_email_ip_time(email,ip_address,attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
