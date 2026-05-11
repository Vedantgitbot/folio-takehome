-- Migration 001: Add scheduled publishing to documents
ALTER TABLE documents ADD COLUMN publish_at TEXT DEFAULT NULL;