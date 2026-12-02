CREATE TABLE IF NOT EXISTS hd_submissions (
 tenant_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 submission_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 mode ENUM('portal','team') NOT NULL,
 action VARCHAR(32) NOT NULL,
 payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 ticket_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,user_id,submission_key),
 FOREIGN KEY(tenant_id,ticket_id) REFERENCES hd_tickets(tenant_id,id),
 FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB;
