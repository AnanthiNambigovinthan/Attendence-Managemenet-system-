<?php
require_once __DIR__ . '/db_connection.php';

// Include PHPMailer manually
require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Your script continues...


error_reporting(E_ALL);
ini_set('display_errors', 1);

date_default_timezone_set('Asia/Kolkata');
$currentDate = date('Y-m-d');
$currentTime = date('H:i');

// Get due scheduled reports
$stmt = $db->prepare("SELECT sr.*, u.username FROM scheduled_reports sr
                      LEFT JOIN users u ON sr.user_id = u.id
                      WHERE sr.is_active = 1 AND sr.next_send_date <= ? AND sr.time_to_send <= ?");
$stmt->bind_param("ss", $currentDate, $currentTime);
$stmt->execute();
$result = $stmt->get_result();

while ($report = $result->fetch_assoc()) {
    $to = $report['recipient_email'];
    $subject = ucfirst($report['report_type']) . " Attendance Report";
    $body = "<h2 style='color: #2c3e50;'>Attendance Report</h2>";
    $body .= "<p>This is your scheduled <strong>{$report['report_type']}</strong> attendance report for <strong>" . date('d M Y') . "</strong>.</p>";

    // Attendance query
    if ($report['user_id']) {
        $attQuery = $db->prepare("SELECT date, status, time_in, time_out 
                                  FROM attendance 
                                  WHERE user_id = ? AND date >= DATE_SUB(?, INTERVAL 7 DAY)
                                  ORDER BY date DESC");
        $attQuery->bind_param("is", $report['user_id'], $currentDate);
    } else {
        $attQuery = $db->prepare("SELECT u.username, a.date, a.status, a.time_in, a.time_out 
                                  FROM attendance a
                                  JOIN users u ON a.user_id = u.id
                                  WHERE a.date >= DATE_SUB(?, INTERVAL 7 DAY)
                                  ORDER BY a.date DESC");
        $attQuery->bind_param("s", $currentDate);
    }

    $attQuery->execute();
    $attendance = $attQuery->get_result();

    if ($attendance->num_rows > 0) {
        $body .= "<table border='1' cellpadding='10' cellspacing='0' style='border-collapse: collapse; margin-top: 20px; font-family: Arial, sans-serif;'>
                    <thead style='background: #f2f2f2;'>
                        <tr>";
        if (!$report['user_id']) {
            $body .= "<th>Username</th>";
        }
        $body .= "<th>Date</th><th>Status</th><th>Time In</th><th>Time Out</th></tr></thead><tbody>";

        while ($row = $attendance->fetch_assoc()) {
            $body .= "<tr>";
            if (!$report['user_id']) {
                $body .= "<td>" . htmlspecialchars($row['username']) . "</td>";
            }
            $body .= "<td>{$row['date']}</td>
                      <td>{$row['status']}</td>
                      <td>{$row['time_in']}</td>
                      <td>{$row['time_out']}</td>
                      </tr>";
        }

        $body .= "</tbody></table>";
    } else {
        $body .= "<p>No attendance records found for the past 7 days.</p>";
    }

    // Send email
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'aarthiignatius@gmail.com'; // your email
        $mail->Password   = 'Kjen xpop dhnq uxvw';       // app password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('aarthiignatius@gmail.com', 'Attendance System');
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);

        $mail->send();
        echo "✅ Report sent to $to<br>";

        // Update next_send_date
        $next = $report['next_send_date'];
        if ($report['report_type'] === 'daily') {
            $next = date('Y-m-d', strtotime($next . ' +1 day'));
        } elseif ($report['report_type'] === 'weekly') {
            $next = date('Y-m-d', strtotime($next . ' +1 week'));
        } elseif ($report['report_type'] === 'monthly') {
            $next = date('Y-m-d', strtotime('first day of next month', strtotime($next)));
        }

        $update = $db->prepare("UPDATE scheduled_reports SET next_send_date = ? WHERE id = ?");
        $update->bind_param("si", $next, $report['id']);
        $update->execute();

    } catch (Exception $e) {
        echo "❌ Failed to send report to $to. Mailer Error: {$mail->ErrorInfo}<br>";
    }
}
?>
