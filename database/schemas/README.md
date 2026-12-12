# Schemas

The canonical database schema lives in the versioned migrations under
`database/migrations/` — that is the source of truth for every table.

This directory holds reference schema dumps (for example, a
`mysqldump --no-data` export taken after a release) for review and
documentation purposes. Reference dumps here are never executed by the
plugin; only migrations change the database.
