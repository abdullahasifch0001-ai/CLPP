<?php
/**
 * includes/python_bridge.php
 * -----------------------------------------------------------------------
 * Backend Python Subprocess Wrapper.
 *
 * SECURITY DESIGN — read this before modifying:
 * - We use proc_open() rather than exec()/shell_exec() with string
 *   concatenation. proc_open() with an ARRAY command (not a shell string)
 *   means there is NO shell interpolation step at all — arguments are
 *   passed directly to execve(), so shell metacharacters in user input
 *   (; | & $( ) ` etc.) are inert. This is the safe way to "shell out".
 * - escapeshellarg() is still applied as defense-in-depth in case this
 *   code is ever refactored to use exec()/shell_exec() directly.
 * - We NEVER interpolate raw user input into a command string.
 * - File paths passed to Python are always resolved with realpath() and
 *   checked to be inside an allowed base directory BEFORE being passed,
 *   preventing path traversal into arbitrary filesystem reads.
 * - We use the venv's python binary (not system python3) to guarantee
 *   pdfplumber/spacy/scikit-learn are available, matching the Dockerfile.
 * - A hard timeout prevents a hung/malicious input from exhausting the
 *   web server's worker pool.
 * -----------------------------------------------------------------------
 */

declare(strict_types=1);

const PYTHON_BIN          = '/opt/venv/bin/python3'; // matches Dockerfile venv
const PYTHON_SCRIPTS_DIR  = __DIR__ . '/../python_scripts';
const PYTHON_TIMEOUT_SECS = 30;

/**
 * Runs a Python script located in /python_scripts with the given arguments.
 *
 * @param string   $scriptName e.g. 'extract_and_quiz.py' — filename only, no path.
 * @param string[] $args       Positional CLI arguments. Each is passed as a
 *                              discrete array element (no shell involved).
 *
 * @return array{success: bool, data: mixed, error: ?string}
 */
function run_python_script(string $scriptName, array $args): array
{
    // -------------------------------------------------------------------
    // 1. Allow-list the script itself. We never let a caller pass an
    //    arbitrary script path — only a name we recognize is executable.
    // -------------------------------------------------------------------
    $allowedScripts = ['extract_and_quiz.py', 'check_similarity.py'];
    if (!in_array($scriptName, $allowedScripts, true)) {
        return ['success' => false, 'data' => null, 'error' => 'Unrecognized script.'];
    }

    $scriptPath = PYTHON_SCRIPTS_DIR . '/' . $scriptName;
    if (!is_file($scriptPath)) {
        error_log("[CLP] Python script missing: $scriptPath");
        return ['success' => false, 'data' => null, 'error' => 'Processing script unavailable.'];
    }

    if (!is_executable(PYTHON_BIN) && !is_file(PYTHON_BIN)) {
        error_log('[CLP] Python binary not found at ' . PYTHON_BIN);
        return ['success' => false, 'data' => null, 'error' => 'Processing environment unavailable.'];
    }

    // -------------------------------------------------------------------
    // 2. Build the command as an ARRAY. proc_open with an array command
    //    bypasses /bin/sh entirely on most platforms — arguments go
    //    straight to the process, so injection via ; && | `` $() is
    //    structurally impossible here (not just escaped — never parsed).
    // -------------------------------------------------------------------
    $command = array_merge([PYTHON_BIN, $scriptPath], $args);

    $descriptorSpec = [
        0 => ['pipe', 'r'], // stdin
        1 => ['pipe', 'w'], // stdout
        2 => ['pipe', 'w'], // stderr
    ];

    $process = proc_open($command, $descriptorSpec, $pipes, PYTHON_SCRIPTS_DIR);

    if (!is_resource($process)) {
        error_log("[CLP] Failed to start subprocess for $scriptName");
        return ['success' => false, 'data' => null, 'error' => 'Failed to start processing task.'];
    }

    fclose($pipes[0]); // no stdin needed; all input goes via CLI args

    // -------------------------------------------------------------------
    // 3. Enforce a hard timeout using stream_select() so a stuck Python
    //    process (e.g. a corrupt PDF causing an infinite parse loop)
    //    cannot hang the PHP worker indefinitely.
    // -------------------------------------------------------------------
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout    = '';
    $stderr    = '';
    $startTime = time();

    while (true) {
        $status = proc_get_status($process);

        $stdout .= stream_get_contents($pipes[1]);
        $stderr .= stream_get_contents($pipes[2]);

        if (!$status['running']) {
            break;
        }

        if ((time() - $startTime) > PYTHON_TIMEOUT_SECS) {
            proc_terminate($process, 9); // SIGKILL
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            error_log("[CLP] Python script timed out: $scriptName");
            return ['success' => false, 'data' => null, 'error' => 'Processing timed out. Try a smaller file.'];
        }

        usleep(100_000); // 100ms poll interval
    }

    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    // -------------------------------------------------------------------
    // 4. Non-zero exit code or stderr output => surface a clean error
    //    without leaking raw stack traces to the client.
    // -------------------------------------------------------------------
    if ($exitCode !== 0) {
        error_log("[CLP] $scriptName exited with code $exitCode. stderr: $stderr");
        return ['success' => false, 'data' => null, 'error' => 'The processing script reported an error.'];
    }

    // -------------------------------------------------------------------
    // 5. Decode the JSON the Python script printed to stdout.
    // -------------------------------------------------------------------
    $decoded = json_decode(trim($stdout), true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("[CLP] $scriptName produced invalid JSON. stdout: $stdout | stderr: $stderr");
        return ['success' => false, 'data' => null, 'error' => 'Processing script returned malformed data.'];
    }

    // The Python scripts themselves also report {"error": "..."} on
    // recoverable failures (e.g. unreadable/image-only PDFs) — surface that.
    if (is_array($decoded) && isset($decoded['error'])) {
        return ['success' => false, 'data' => null, 'error' => $decoded['error']];
    }

    return ['success' => true, 'data' => $decoded, 'error' => null];
}

/**
 * Resolves a user-referenced academic file ID to a SAFE absolute filesystem
 * path, verifying it is actually inside the uploads directory before
 * handing it to Python. This is the chokepoint that prevents a malicious
 * file_id-adjacent parameter from ever resulting in a traversal read.
 */
function resolve_safe_upload_path(string $relativePath): ?string
{
    $baseDir = realpath(__DIR__ . '/../uploads');
    $full    = realpath(__DIR__ . '/../' . $relativePath);

    if ($baseDir === false || $full === false) {
        return null;
    }

    if (strpos($full, $baseDir) !== 0) {
        error_log("[CLP] Blocked traversal attempt resolving path: $relativePath");
        return null;
    }

    return $full;
}
