<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * Shared attendance machine downloader used by:
 * - Attendance::download_all()  (all machines)
 * - Attendance::download_log()  (single machine)
 * - spark attendance:download   (scheduled CLI job)
 *
 * Downloads logs via SOAP in one request, inserts new rows with insertBatch,
 * and records/updates employee_late from the employee's first check-in scan
 * (inside the schedule's start_scan_in..end_scan_in window).
 */
class AttendanceDownloader
{
    /** Batch size for bulk inserts. */
    private const BATCH_SIZE = 500;

    protected BaseConnection $db;
    protected int $connectTimeout;
    protected int $streamTimeout;
    protected int $port;

    public function __construct(
        ?BaseConnection $db = null,
        int $connectTimeout = 1,
        int $streamTimeout = 10,
        int $port = 80
    ) {
        $this->db             = $db ?? Database::connect();
        $this->connectTimeout = $connectTimeout;
        $this->streamTimeout  = $streamTimeout;
        $this->port           = $port;
    }

    /**
     * Download logs from one machine and store them together with late records.
     *
     * @param object $machine Row from attendance_machine (id, ip, key, name)
     * @return array{success: bool, message: string, inserted: int, late_inserted: int, late_updated: int}
     */
    public function downloadMachine(object $machine): array
    {
        try {
            $buffer = $this->fetchFromMachine($machine);

            if ($buffer['success'] === false) {
                return $this->result(false, $buffer['message']);
            }

            $rows = $this->parseRows($buffer['buffer']);

            if ($rows === null) {
                return $this->result(false, 'Failed to parse XML response');
            }

            return $this->ingestRows($machine, $rows);
        } catch (\Throwable $e) {
            log_message('error', 'AttendanceDownloader error on machine ' . ($machine->ip ?? '?') . ': ' . $e->getMessage());

            return $this->result(false, "Error: {$e->getMessage()}");
        }
    }

    /**
     * Fetch raw SOAP response from the fingerprint machine socket.
     *
     * @return array{success: bool, message: string, buffer: string}
     */
    public function fetchFromMachine(object $machine): array
    {
        $ip = trim((string)($machine->ip ?? ''));
        if ($ip === '') {
            return ['success' => false, 'message' => 'Connection failed', 'buffer' => ''];
        }

        $connect = @fsockopen($ip, $this->port, $errno, $errstr, $this->connectTimeout);

        if (!$connect) {
            $message = 'Connection failed';
            if (!empty($errstr)) {
                $message .= " ({$errstr})";
            }

            return ['success' => false, 'message' => $message, 'buffer' => ''];
        }

        try {
            $key = htmlspecialchars((string)($machine->key ?? '0'), ENT_XML1);
            $request = '<GetAttLog><ArgComKey xsi:type="xsd:integer">'
                . $key
                . '</ArgComKey><Arg><PIN xsi:type="xsd:integer">All</PIN></Arg></GetAttLog>';

            $newLine = "\r\n";
            fwrite($connect, 'POST /iWsService HTTP/1.0' . $newLine);
            fwrite($connect, 'Content-Type: text/xml' . $newLine);
            fwrite($connect, 'Content-Length: ' . strlen($request) . $newLine . $newLine);
            fwrite($connect, $request . $newLine);

            stream_set_timeout($connect, $this->streamTimeout);

            $buffer = '';
            while (!feof($connect)) {
                $response = fgets($connect, 2048);
                if ($response === false) {
                    break;
                }
                $buffer .= $response;
            }

            $meta = stream_get_meta_data($connect);
        } finally {
            fclose($connect);
        }

        if (!empty($meta['timed_out'])) {
            return ['success' => false, 'message' => 'Response timed out', 'buffer' => ''];
        }

        if ($buffer === '') {
            return ['success' => false, 'message' => 'Empty response', 'buffer' => ''];
        }

        return ['success' => true, 'message' => '', 'buffer' => $buffer];
    }

    /**
     * Parse <GetAttLogResponse>...</GetAttLogResponse> rows from machine response.
     *
     * @return array<int, \SimpleXMLElement>|null Null when XML cannot be parsed.
     */
    public function parseRows(string $buffer): ?array
    {
        $startPos = strpos($buffer, '<GetAttLogResponse>');
        $endPos   = strpos($buffer, '</GetAttLogResponse>');

        if ($startPos === false || $endPos === false || $endPos <= $startPos) {
            return null;
        }

        $xml = substr($buffer, $startPos, $endPos - $startPos + strlen('</GetAttLogResponse>'));
        $xml = '<?xml version="1.0"?>' . $xml;

        $previous = libxml_use_internal_errors(true);
        $parsed   = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($parsed === false) {
            return null;
        }

        $rows = [];
        foreach ($parsed->Row as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Insert new attendance rows (deduplicated against DB and inside response)
     * and update employee_late for affected dates atomically per call.
     *
     * @param array<int, \SimpleXMLElement> $rows
     * @return array{success: bool, message: string, inserted: int, late_inserted: int, late_updated: int}
     */
    public function ingestRows(object $machine, array $rows): array
    {
        try {
            $candidates = [];

            foreach ($rows as $data) {
                $rawPin      = trim((string)($data->PIN ?? ''));
                $rawDateTime = trim((string)($data->DateTime ?? ''));

                if ($rawPin === '' || $rawDateTime === '' || !is_numeric($rawPin)) {
                    continue;
                }

                $parts = explode(' ', $rawDateTime);
                if (count($parts) < 2 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[0])) {
                    continue;
                }

                $timestamp = strtotime($rawDateTime);
                if ($timestamp === false) {
                    continue;
                }

                $pin      = (int)$rawPin;
                $dateTime = date('Y-m-d H:i:s', $timestamp);
                $date     = date('Y-m-d', $timestamp);
                $time     = date('H:i:s', $timestamp);
                $verified = (int)trim((string)($data->Verified ?? '0'));
                $status   = trim((string)($data->Status ?? '0'));

                $dedupKey = $this->attendanceKey($pin, $dateTime, $verified, $status);

                // Ignore duplicates inside the same machine response.
                if (isset($candidates[$dedupKey])) {
                    continue;
                }

                $now = date('Y-m-d H:i:s');

                $candidates[$dedupKey] = [
                    'attendance_machine_id' => (int)$machine->id,
                    'pin'                   => $pin,
                    'datetime'              => $dateTime,
                    'date'                  => $date,
                    'time'                  => $time,
                    'verified'              => $verified,
                    'status'                => $status,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ];
            }

            if ($candidates === []) {
                return $this->result(true, 'Success (0 data)');
            }

            $machineId = (int)$machine->id;
            $datetimes = array_column($candidates, 'datetime');
            $minDateTime = min($datetimes);
            $maxDateTime = max($datetimes);

            // Clear any leftover failure flag from earlier transactions on this
            // shared connection and make failed queries throw immediately so we
            // can roll back the whole machine batch cleanly.
            $this->db->resetTransStatus();
            $this->db->transException(true);
            $this->db->transBegin();

            try {
                $existing = $this->db->table('attendance')
                    ->select('pin, datetime, verified, status')
                    ->where('attendance_machine_id', $machineId)
                    ->where('datetime >=', $minDateTime)
                    ->where('datetime <=', $maxDateTime)
                    ->get()
                    ->getResultArray();

                $existingKeys = [];
                foreach ($existing as $existingRow) {
                    $key = $this->attendanceKey(
                        $existingRow['pin'],
                        (string)$existingRow['datetime'],
                        $existingRow['verified'],
                        $existingRow['status']
                    );
                    $existingKeys[$key] = true;
                }

                $toInsert = [];
                foreach ($candidates as $key => $row) {
                    if (!isset($existingKeys[$key])) {
                        $toInsert[] = $row;
                    }
                }

                if ($toInsert !== []) {
                    $this->db->table('attendance')->insertBatch($toInsert, self::BATCH_SIZE);
                }

                $inserted = count($toInsert);

                $lateStats = ['inserted' => 0, 'updated' => 0, 'soft_deleted' => 0];
                if ($inserted > 0) {
                    $affectedDates = array_values(array_unique(array_column($toInsert, 'date')));
                    sort($affectedDates);

                    $lateStats = $this->recordLateForDates($affectedDates);
                }

                if ($this->db->transStatus() === false || ! $this->db->transCommit()) {
                    throw new \RuntimeException('Database transaction failed while saving attendance data.');
                }

                return [
                    'success'       => true,
                    'message'       => "Success ({$inserted} data)",
                    'inserted'      => $inserted,
                    'late_inserted' => $lateStats['inserted'],
                    'late_updated'  => $lateStats['updated'],
                ];
            } catch (\Throwable $e) {
                $this->db->transRollback();
                $this->db->resetTransStatus();
                throw $e;
            } finally {
                $this->db->transException(false);
            }
        } catch (\Throwable $e) {
            log_message('error', 'AttendanceDownloader ingest error: ' . $e->getMessage());

            return $this->result(false, "Error: {$e->getMessage()}");
        }
    }

    /**
     * Record late arrivals into employee_late based on the first check-in scan
     * of each scheduled employee on the given dates.
     *
     * Rules (decision A1):
     * - First scan is MIN(time) on schedule date within start_scan_in..end_scan_in
     *   (same definition of jam_masuk as the attendance report).
     * - Late when first scan > working_hours.entry_time.
     * - Insert new row only when no employee_late row exists at all for PIN+date
     *   (previously soft-deleted rows are respected and never recreated).
     * - Update late_hour of existing active auto-generated rows (information
     *   empty/NULL) when it differs from the accurate first scan.
     * - Soft-delete active auto-generated rows when a verified on-time first
     *   scan (<= entry_time) proves they were false positives from later scans.
     * - Manual rows with non-empty information and soft-deleted rows are never
     *   modified.
     *
     * Runs on the current connection (participates in caller transaction).
     *
     * @param array<int, string> $dates List of Y-m-d dates
     * @return array{inserted: int, updated: int, soft_deleted: int}
     */
    public function recordLateForDates(array $dates): array
    {
        $dates = array_values(array_unique(array_filter($dates, static function ($d) {
            return is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;
        })));
        sort($dates);

        $stats = ['inserted' => 0, 'updated' => 0, 'soft_deleted' => 0];
        if ($dates === []) {
            return $stats;
        }

        foreach ($dates as $date) {
            $schedules = $this->db->table('employee_schedule es')
                ->select('es.employee_pin, wh.entry_time, wh.start_scan_in, wh.end_scan_in')
                ->join('employee e', 'e.id = es.employee_id', 'inner')
                ->join('working_days wd', 'wd.id = es.working_days_id', 'inner')
                ->join('working_hours wh', 'wh.id = wd.working_hours_id', 'inner')
                ->where('es.date', $date)
                ->where('es.deleted_at', null)
                ->where('e.employee_status_id !=', 3)
                ->get()
                ->getResultArray();

            if ($schedules === []) {
                continue;
            }

            // Map schedule per PIN; if multiple active schedules exist on the
            // same date, use the earliest entry_time deterministically.
            $schedByPin = [];
            foreach ($schedules as $sch) {
                $pin = (int)$sch['employee_pin'];
                if (!isset($schedByPin[$pin]) || $sch['entry_time'] < $schedByPin[$pin]['entry_time']) {
                    $schedByPin[$pin] = [
                        'entry_time'    => (string)$sch['entry_time'],
                        'start_scan_in' => (string)$sch['start_scan_in'],
                        'end_scan_in'   => (string)$sch['end_scan_in'],
                    ];
                }
            }

            $pins = array_keys($schedByPin);

            // Single indexed query for all check-in scans of scheduled PINs.
            $scanRows = $this->db->table('attendance')
                ->select('pin, time')
                ->where('date', $date)
                ->where('deleted_at', null)
                ->whereIn('pin', $pins)
                ->get()
                ->getResultArray();

            $firstScan = [];
            foreach ($scanRows as $scan) {
                $pin  = (int)$scan['pin'];
                $time = (string)$scan['time'];
                if ($time === '' || !isset($schedByPin[$pin])) {
                    continue;
                }

                $sch = $schedByPin[$pin];
                if ($time < $sch['start_scan_in'] || $time > $sch['end_scan_in']) {
                    continue;
                }

                if (!isset($firstScan[$pin]) || $time < $firstScan[$pin]) {
                    $firstScan[$pin] = $time;
                }
            }

            // Load existing employee_late rows (including soft-deleted) once.
            $existingRows = $this->db->table('employee_late')
                ->select('id, employee_pin, entry_time, late_hour, information, deleted_at')
                ->where('date', $date)
                ->whereIn('employee_pin', $pins)
                ->get()
                ->getResultArray();

            $existingByPin = [];
            foreach ($existingRows as $row) {
                $existingByPin[(int)$row['employee_pin']][] = $row;
            }

            $now = date('Y-m-d H:i:s');
            $toInsert = [];
            $toSoftDeleteIds = [];

            foreach ($schedByPin as $pin => $sch) {
                $first = $firstScan[$pin] ?? null;
                $isLate = ($first !== null && $first > $sch['entry_time']);

                if ($isLate) {
                    if (!isset($existingByPin[$pin])) {
                        $toInsert[] = [
                            'employee_pin' => $pin,
                            'date'         => $date,
                            'entry_time'   => $sch['entry_time'],
                            'late_hour'    => $first,
                            'information'  => null,
                            'created_at'   => $now,
                            'updated_at'   => $now,
                        ];
                        continue;
                    }

                    // Row(s) exist: only correct active auto-generated rows.
                    foreach ($existingByPin[$pin] as $existing) {
                        if (! $this->isEditableAutoRow($existing)) {
                            continue;
                        }

                        if ((string)$existing['late_hour'] !== $first || (string)($existing['entry_time'] ?? '') !== $sch['entry_time']) {
                            $this->db->table('employee_late')
                                ->where('id', (int)$existing['id'])
                                ->update([
                                    'entry_time' => $sch['entry_time'],
                                    'late_hour'  => $first,
                                    'updated_at' => $now,
                                ]);
                            $stats['updated']++;
                        }
                    }
                } elseif ($first !== null && $first <= $sch['entry_time']) {
                    // Verified on-time first scan exists: clean up false-positive
                    // auto rows (e.g. caused by an earlier late scan from another
                    // machine arriving after a later scan was already imported).
                    foreach ($existingByPin[$pin] ?? [] as $existing) {
                        if ($this->isEditableAutoRow($existing)) {
                            $toSoftDeleteIds[] = (int)$existing['id'];
                        }
                    }
                }
            }

            if ($toSoftDeleteIds !== []) {
                foreach (array_chunk($toSoftDeleteIds, self::BATCH_SIZE) as $chunkIds) {
                    $this->db->table('employee_late')
                        ->whereIn('id', $chunkIds)
                        ->update([
                            'deleted_at' => $now,
                            'updated_at' => $now,
                        ]);
                    $stats['soft_deleted'] += count($chunkIds);
                }
            }

            if ($toInsert !== []) {
                $this->db->table('employee_late')->insertBatch($toInsert, self::BATCH_SIZE);
                $stats['inserted'] += count($toInsert);
            }
        }

        return $stats;
    }

    /**
     * Only active (not soft-deleted) rows without manual notes may be changed.
     */
    private function isEditableAutoRow(array $row): bool
    {
        if ($row['deleted_at'] !== null) {
            return false;
        }

        $info = $row['information'];
        return ($info === null || trim((string)$info) === '');
    }

    private function attendanceKey($pin, string $dateTime, $verified, $status): string
    {
        // datetime from DB is canonical Y-m-d H:i:s; normalize string format too.
        $normalizedDateTime = date('Y-m-d H:i:s', strtotime($dateTime) ?: 0);

        return ((int)$pin) . '|' . $normalizedDateTime . '|' . ((int)$verified) . '|' . ((string)$status);
    }

    private function result(bool $success, string $message, int $inserted = 0, int $lateInserted = 0, int $lateUpdated = 0): array
    {
        return [
            'success'       => $success,
            'message'       => $message,
            'inserted'      => $inserted,
            'late_inserted' => $lateInserted,
            'late_updated'  => $lateUpdated,
        ];
    }
}
