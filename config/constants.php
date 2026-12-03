<?php
declare(strict_types=1);

/**
 * Fixed application constants for MemoryWall Live (v2).
 * These are system-wide rules and limits, not per-event admin settings.
 */

// Visitor account validation
const USERNAME_MIN_LENGTH = 3;
const USERNAME_MAX_LENGTH = 30;
const DISPLAY_NAME_MIN_LENGTH = 2;
const DISPLAY_NAME_MAX_LENGTH = 40;
const PASSWORD_MIN_LENGTH = 8;

// Login throttling (5 failed attempts within 10 minutes)
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 600;

// Upload & image processing limits
const MAX_FILE_BYTES = 5 * 1024 * 1024; // 5 MB
const MAX_FILES_PER_UPLOAD = 5;
const DEFAULT_MAX_PHOTOS_PER_VISITOR = 15;
const ALLOWED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];
const IMAGE_MAX_SIDE_PX = 1920;
const IMAGE_MAX_PIXELS = 25000000;
const IMAGE_JPEG_QUALITY = 85;

// Slideshow & retention defaults
const POLL_INTERVAL_SECONDS = 4;
const DEFAULT_SECONDS_PER_PHOTO = 6;
const MAX_SLIDESHOW_ITEMS = 200;
const DEFAULT_RETENTION_DAYS = 7;
