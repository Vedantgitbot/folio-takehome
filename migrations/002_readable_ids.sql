-- Migration 002: Add human-readable slug IDs to documents
ALTER TABLE documents ADD COLUMN slug TEXT DEFAULT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS idx_documents_slug ON documents(slug);