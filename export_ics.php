<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Session.php';
require_once __DIR__ . '/src/Database/connect.inc.php';
require_once __DIR__ . '/src/Repository/TaskRepository.php';
require_once __DIR__ . '/src/Ics.php';

Session::start();
$tasks = (new TaskRepository(Database::getConnection()))->findAll(['sort' => 'due_asc']);
$lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//TaskManager//Tasks//EN',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
];

$now = gmdate('Ymd\THis\Z');
foreach ($tasks as $task) {
    if ($task->getDueDate() === null) continue;
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $task->getDueDate(), new DateTimeZone('Asia/Baku'));
    if ($start === false) continue;
    $end = $start->modify('+1 day');
    $lines[] = 'BEGIN:VEVENT';
    $lines[] = 'UID:task-' . $task->getIdTask() . '@taskmanager.local';
    $lines[] = 'DTSTAMP:' . $now;
    $lines[] = 'DTSTART;VALUE=DATE:' . $start->format('Ymd');
    $lines[] = 'DTEND;VALUE=DATE:' . $end->format('Ymd');
    $lines[] = 'SUMMARY:' . escapeIcsText($task->getTitleTask());
    $lines[] = 'DESCRIPTION:' . escapeIcsText(($task->getDescription() ?? '') . "\nStatus: " . $task->getStatusName());
    $lines[] = 'END:VEVENT';
}
$lines[] = 'END:VCALENDAR';
$calendar = implode("\r\n", array_map('foldIcsLine', $lines)) . "\r\n";

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="taskmanager.ics"');
header('X-Content-Type-Options: nosniff');
echo $calendar;
