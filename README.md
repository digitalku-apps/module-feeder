# Module Feeder

Syncs academic data to **Neo Feeder PDDikti** (the `ws/live2.php` web service).

> Tested against simulated Feeder responses (`Http::fake`), **not yet** against a real Neo Feeder server.

## Features

- **Settings → Neo Feeder**: address, username, password (stored encrypted). The `GetToken` token
  is stored encrypted in the cache and refreshed automatically when rejected. Credentials are never written to logs.
- **System → Neo Feeder** (`feeder.sync.view` / `feeder.sync.run`): test the connection, choose the data, a
  **dry-run** mode (without contacting Feeder), the sync history, and a per-row log (succeeded / error / skipped).
- Step-by-step sync through the queue: one job per data type, in order according to dependencies.
  Data unchanged since the last sync is skipped; each record's Feeder ID is stored in `dk_feeder_map`.
- A connection error stops the sync; a per-row error (incomplete data, rejected by Feeder) is recorded and the sync continues.

## Registering data (in the application)

```php
use Digitalku\Modules\Feeder\Contracts\FeederEntity;

$this->app->tag([MahasiswaEntity::class], FeederEntity::TAG);
```

See `src/Contracts/FeederEntity.php` and `FeederContext` (`insert`, `update`, `get`, `ref`, `keep`).
