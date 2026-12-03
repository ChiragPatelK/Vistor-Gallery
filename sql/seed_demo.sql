-- Demo seed data for MemoryWall Live (v2)
-- Safe to re-run (uses INSERT IGNORE).
-- Demo visitor password for both accounts: password

INSERT IGNORE INTO visitors (id, username, display_name, password_hash) VALUES
  (1, 'riya', 'Riya Sharma', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
  (2, 'arjun', 'Arjun Mehta', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

INSERT IGNORE INTO events (id, title, slug, qr_token, display_key, status, uploads_enabled) VALUES
  (1, 'College Tech Fest 2026', 'college-tech-fest-2026', 'a1b2c3d4e5f60718293a4b5c6d7e8f90', '9f8e7d6c5b4a39281706f5e4d3c2b1a0', 'live', 1);

INSERT IGNORE INTO event_settings (event_id, seconds_per_photo, show_names, max_photos_per_visitor, retention_days) VALUES
  (1, 6, 1, 15, 7);
