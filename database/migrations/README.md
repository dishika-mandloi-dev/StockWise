# StockWise Database Migrations

This directory holds **versioned, incremental SQL migration scripts** so future phases never destroy or reset existing business data.

## Naming Convention
`NNN_short_description.sql` (zero-padded 3-digit sequence):
- `001_initial_schema.sql` — Baseline schema snapshot marker (see `../schema.sql` for fresh install).
- Future changes (Phase 02+): `002_add_example_column.sql`, `003_add_index_xyz.sql`, etc.

## Rules
1. Every migration MUST be recorded in the `schema_migrations` table once applied.
2. Never edit an already-applied migration file; create a new numbered migration instead.
3. Always test migrations on a backup or dev copy before applying to production data.
