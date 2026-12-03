<?php
declare(strict_types=1);

// Start explicitly on the local machine; the CRM web request only enqueues jobs.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--confirm-real-send') {
    fwrite(STDERR, "Usage: php automessage/personal-daemon.php --confirm-real-send\n");
    exit(1);
}
chdir(dirname(__DIR__));
require_once 'config.inc.php';
require_once 'automessage/src/CampaignStore.php';

use Cusc\AutoMessage\CampaignStore;

$store = CampaignStore::connect($dbconfig);
echo "Worker Zalo cá nhân local đang chờ chiến dịch. Dừng bằng Ctrl+C.\n";
while (true) {
    $id = $store->database()->query("SELECT id FROM cusc_am_campaign
        WHERE channel = 'ZALO_PERSONAL' AND status = 'QUEUED'
        ORDER BY created_at, id LIMIT 1")->fetchColumn();
    if (is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id)) {
        $command = [PHP_BINARY, __DIR__ . '/campaign-worker.php', 'run', $id, '--confirm-real-send'];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
            dirname(__DIR__), null, ['bypass_shell' => true]);
        if (is_resource($process)) {
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
            $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
            $code = proc_close($process);
            echo gmdate('c'), ' · ', $id, ' · ', $code === 0 ? 'batch completed' : 'batch stopped', PHP_EOL;
            if ($code !== 0) {
                // Stop on account mismatch, network failure or another worker error.
                fwrite(STDERR, "Worker dừng. Kiểm tra kết nối và trạng thái chiến dịch trong CRM.\n");
                exit(1);
            }
            $batch = json_decode((string) $output, true);
            if (!is_array($batch) || !is_array($batch['results'] ?? null)) {
                fwrite(STDERR, "Không đọc được kết quả batch; dừng để đối soát.\n");
                exit(1);
            }
            // Each recipient has a terminal result. An uncertain result is never retried,
            // but other pending recipients in the campaign may still be processed.
        } else {
            fwrite(STDERR, "Không khởi động được worker.\n");
            exit(1);
        }
    }
    sleep(5);
}
