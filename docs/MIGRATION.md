# AzuraCast → MCast Migration Guide / Guia de Migração

MCast includes a built-in migration tool supporting **multiple stations**, **large media libraries (50+ GB)**, **playlists & schedules**, **song history**, and **podcasts/episodes**.

---

## Interactive Menu (Recommended)

After installing MCast (`./docker.sh install`), run:

```bash
./docker.sh migrate-azuracast
```

Choose one of the 3 options:

### 1. Local AzuraCast (Same Server)
Use when AzuraCast is running in Docker on the **same host** as MCast.
- Exports only `dump.sql` (lightweight).
- Copies `media/`, `podcasts/`, and `album_art/` directly between Docker volumes (`rsync` / `cp -a`) — no `/tmp` or Nginx upload size limits.
- Automatically migrates **all stations** (or set `SOURCE_STATION=short_name` for a single station).

### 2. Remote AzuraCast (Another Server via SSH + `rsync`)
Use when installing MCast on a **new server** while AzuraCast stays live on the **old server** (zero downtime during migration).

```bash
REMOTE_HOST=ubuntu@old-server.example.com \
SSH_KEY=~/.ssh/id_ed25519 \
REMOTE_SUDO=1 \
./migrate-from-azuracast.sh
```

- Connects via SSH to export `dump.sql`.
- Syncs `media/`, `podcasts/`, and `album_art/` directly from the old server to the new server via `rsync`.
- Supports `DRY_RUN=1` to validate everything before executing.

### 3. Web Migration Wizard (`/migrate`)
Use when SSH between servers is not available:
1. Export a backup `.zip` from AzuraCast.
2. Get your migration token on the MCast host:
   ```bash
   docker exec mcast cat /var/azuracast/migration_token
   ```
3. Open `http://<YOUR-MCAST-IP>:8880/migrate?token=<TOKEN>` in your browser and upload the backup.
