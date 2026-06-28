# Collaborative Learning Platform (CLP)

A cloud-deployable study-group platform combining PHP 8.2 (Apache) with a
local Python 3 NLP layer (no external AI API calls) for quiz generation and
plagiarism/similarity checking.

## Architecture

```
clp/
├── Dockerfile                  # PHP 8.2-apache + Python 3 venv, single container
├── docker-compose.yml          # LOCAL testing only (app + MySQL 8)
├── .dockerignore
├── .env.example                 # Copy values into your host's env var settings
├── .htaccess                    # mod_rewrite + blocks direct access to /includes, /config, /python_scripts
├── config/
│   └── db.php                   # PDO MySQL connection, reads env vars
├── database/
│   └── schema.sql               # Full MySQL 8.0 schema (9 tables + trigger)
├── includes/
│   ├── bootstrap.php            # Sessions, RBAC, CSRF, invite-code helper
│   ├── navbar.php                # Shared nav partial
│   └── python_bridge.php        # Sandboxed proc_open() wrapper for Python scripts
├── python_scripts/
│   ├── extract_and_quiz.py      # pdfplumber + spaCy -> fill-in-the-blank quiz
│   └── check_similarity.py      # TF-IDF + cosine similarity -> plagiarism score
├── assets/css/clp-theme.css     # Visual identity layered on Bootstrap 5
├── index.php                     # Login / Register
├── auth_handler.php
├── teacher_dashboard.php
├── student_dashboard.php
├── group_workspace.php           # AJAX chat + anonymous mode
├── group_handler.php             # create / join groups
├── task_handler.php              # sub-task toggle + points
├── chat_handler.php
├── upload_handler.php
├── generate_quiz_handler.php
└── check_similarity_handler.php
```

## 1. Provision a managed MySQL database

Use Aiven, PlanetScale, Render MySQL, or AWS RDS. Run the schema:

```bash
mysql -h <DB_HOST> -P <DB_PORT> -u <DB_USER> -p <DB_NAME> < database/schema.sql
```

## 2. Set environment variables on your hosting platform

Copy the keys from `.env.example` into your platform's environment variable
settings (Render → Environment, Railway → Variables):

```
APP_ENV=production
DB_HOST=...
DB_NAME=...
DB_USER=...
DB_PASS=...
DB_PORT=3306
```

**Never commit a real `.env` file.** `.dockerignore` already excludes it.

## 3. Deploy

### Render / Railway
Both platforms auto-detect the `Dockerfile` and build it directly — no extra
configuration needed beyond setting the environment variables above and the
exposed port (80, already declared via `EXPOSE 80`).

### AWS (ECS / Elastic Beanstalk)
Push the image to ECR and deploy as a Fargate service, or use Elastic
Beanstalk's "Docker platform" and upload this directory as a zip. Either way,
inject the same environment variables via the task definition / EB
configuration.

## 4. Local testing before you deploy

```bash
docker compose up --build
# App available at http://localhost:8080
```

`docker-compose.yml` spins up a local MySQL 8 container and auto-loads
`database/schema.sql` on first boot — this is for development only; in
production you point at your managed MySQL instance instead.

## Security notes baked into this codebase

- **Passwords**: BCRYPT via `password_hash()`/`password_verify()` — never
  reversible, never compared manually.
- **SQL**: 100% PDO prepared statements, no string-concatenated queries.
- **File uploads**: real MIME-type sniffing via `finfo` (not the client's
  `Content-Type` header), server-generated filenames, path-containment
  checks, 50MB hard cap enforced both in PHP and in `php.ini`.
- **Python subprocess calls**: `proc_open()` with an **array** command (not
  a shell string) — shell metacharacters in user input are structurally
  inert, not just escaped. Script names are allow-listed; a 30s timeout
  prevents a stuck process from exhausting server resources.
- **Anonymous chat mode**: the real sender is still stored server-side
  (for moderation), but `chat_handler.php` never includes the real name in
  any API response for a message flagged anonymous — enforced at the data
  layer, not just hidden in the UI.
- **RBAC**: every handler calls `require_role([...])`; group/file/task
  ownership is re-checked server-side on every request, not just inferred
  from the UI the request came from.

## Known scaling notes (for a future iteration, not required now)

- Chat uses 2-second polling, not WebSockets — fine for study-group volumes,
  but swap in something like Pusher, Soketi, or a Node/WS sidecar if you
  need true real-time at scale.
- `check_similarity_handler.php` passes submission text as a CLI argument;
  for very long essays approaching OS argv limits, switch to writing both
  texts to temp files and passing file paths instead (the bridge already
  validates paths the same way).
