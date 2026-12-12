# Migrations

Database changes are versioned migrations, never ad-hoc queries.

## Contract

Each file in `database/migrations/` is named `NNN-name.php` (for example
`001-initial.php`) and **returns** an array:

```php
return array(
    'version'     => '1.0.0',
    'description' => 'Create core network tables.',
    'up'          => function ( $wpdb ) {
        // Create / alter tables here. Use dbDelta() for table creation.
    },
);
```

## Rules

- The Migrator (`includes/Database/Migrator.php`) runs pending migrations
  in `version_compare()` order and records each version in the network
  option `ecommerce_saas_manager_db_version` only after it succeeds.
- Never edit a migration that has already run on any environment. Add a
  new migration instead.
- Table creation must use `dbDelta()` with dbDelta-compatible SQL (one
  statement per table, `PRIMARY KEY` with two spaces, named `KEY`
  indexes, no `IF NOT EXISTS`).
- Always use `$wpdb->base_prefix` for network tables and `$wpdb->prepare()`
  for every query with variables. Never write to WooCommerce HPOS tables
  directly — use the WooCommerce CRUD APIs.
- Migrations must be re-runnable-safe where possible and must not delete
  business or customer data.
