<?php

namespace App\Commands;

use App\Libraries\AttendanceDownloader;
use App\Models\AttendanceMachineModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class AttendanceDownload extends BaseCommand
{
    protected $group = 'Attendance';
    protected $name = 'attendance:download';
    protected $description = 'Download attendance logs from all attendance machines.';

    public function run(array $params)
    {
        set_time_limit(0);

        $machineModel = new AttendanceMachineModel();
        $downloader = new AttendanceDownloader();

        $machines = $machineModel->where('deleted_at', null)->findAll();
        $details = [];
        $success = 0;
        $failed = 0;
        $totalInserted = 0;

        foreach ($machines as $machine) {
            $result = $downloader->downloadMachine($machine);
            $name = $machine->name ?? $machine->ip;

            if ($result['success']) {
                $success++;
                $totalInserted += $result['inserted'] ?? 0;
                CLI::write("{$name}: {$result['message']}", 'green');
            } else {
                $failed++;
                CLI::write("{$name}: {$result['message']}", 'red');
            }

            $details[] = [
                'name'    => $name,
                'success' => $result['success'],
                'message' => $result['message'],
            ];
        }

        CLI::write("Completed. Success: {$success}, Failed: {$failed}");

        $params['email'] = $this->resolveTargetEmail($params['email'] ?? null);
        if ($params['email']) {
            $this->sendNotification($details, $success, $failed, $totalInserted, $params['email']);
        }
    }

    private function resolveTargetEmail(?string $email): string
    {
        if (!empty($email)) {
            return $email;
        }

        $envEmail = env('app.notificationEmail');
        if (!empty($envEmail)) {
            return $envEmail;
        }

        return '';
    }

    private function sendNotification(array $details, int $success, int $failed, int $totalInserted, string $to): void
    {
        $emailService = \Config\Services::email();

        $rowsHtml = '';
        foreach ($details as $d) {
            $color   = $d['success'] ? '#28a745' : '#dc3545';
            $icon    = $d['success'] ? 'OK' : 'GAGAL';
            $rowsHtml .= "<tr>
                <td style='padding:8px;border:1px solid #ddd;'>{$d['name']}</td>
                <td style='padding:8px;border:1px solid #ddd;color:{$color};font-weight:bold;'>{$icon}</td>
                <td style='padding:8px;border:1px solid #ddd;'>{$d['message']}</td>
            </tr>";
        }

        $subject = "Attendance Download " . date('Y-m-d H:i') . " - Sukses {$success}/" . ($success + $failed);

        $message = "<h3>Laporan Download Absensi Otomatis</h3>
            <p>Waktu: <strong>" . date('Y-m-d H:i:s') . "</strong></p>
            <p>Total data baru tersimpan: <strong>{$totalInserted}</strong></p>
            <table style='border-collapse:collapse;width:100%;font-family:Arial,sans-serif;font-size:14px;'>
                <thead>
                    <tr style='background:#f2f2f2;'>
                        <th style='padding:8px;border:1px solid #ddd;text-align:left;'>Mesin</th>
                        <th style='padding:8px;border:1px solid #ddd;text-align:left;'>Status</th>
                        <th style='padding:8px;border:1px solid #ddd;text-align:left;'>Detail</th>
                    </tr>
                </thead>
                <tbody>{$rowsHtml}</tbody>
            </table>
            <br>
            <p>Terima kasih.</p>";

        $emailService->setTo($to);
        $emailService->setSubject($subject);
        $emailService->setMessage($message);

        try {
            if ($emailService->send()) {
                CLI::write("Notification email sent to {$to}", 'green');
            } else {
                CLI::write('Notification email FAILED: ' . $emailService->printDebugger(['headers']), 'red');
            }
        } catch (\Throwable $e) {
            CLI::write('Notification email EXCEPTION: ' . $e->getMessage(), 'red');
            log_message('error', 'Attendance email exception: ' . $e->getMessage());
        }
    }

}
