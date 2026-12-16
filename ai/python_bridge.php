<?php
/**
 * PHP -> Python AI Bridge
 * Invokes python_ai_service.py cleanly via STDIN/STDOUT JSON without requiring a separate daemon.
 */
function call_python_ai(array $payload): ?array {
    $scriptPath = __DIR__ . DIRECTORY_SEPARATOR . "python_ai_service.py";
    if (!file_exists($scriptPath)) {
        return null;
    }

    $candidates = [
        "C:\\Python315\\python.exe",
        "C:\\Python314\\python.exe",
        "C:\\Python313\\python.exe",
        "C:\\Python312\\python.exe",
        "C:\\Python311\\python.exe",
        "python",
        "py"
    ];

    $pythonBin = null;
    foreach ($candidates as $cand) {
        if (strpos($cand, "\\") !== false) {
            if (file_exists($cand)) {
                $pythonBin = $cand;
                break;
            }
        } else {
            $pythonBin = $cand;
            break;
        }
    }

    if (!$pythonBin) {
        return null;
    }

    $cmd = escapeshellarg($pythonBin) . " " . escapeshellarg($scriptPath);
    $descriptors = [
        0 => ["pipe", "r"],
        1 => ["pipe", "w"],
        2 => ["pipe", "w"]
    ];

    $env = [
        "PYTHONIOENCODING" => "utf-8",
        "SystemRoot" => getenv("SystemRoot") ?: "C:\\Windows",
        "PATH" => getenv("PATH") ?: ""
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, __DIR__, $env);
    if (!is_resource($process)) {
        return null;
    }

    $jsonInput = json_encode($payload, JSON_UNESCAPED_UNICODE);
    fwrite($pipes[0], $jsonInput !== false ? $jsonInput : "{}");
    fclose($pipes[0]);

    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);

    $exitCode = proc_close($process);
    if ($exitCode !== 0 || !$stdout) {
        return null;
    }

    $decoded = json_decode(trim($stdout), true);
    return is_array($decoded) ? $decoded : null;
}
