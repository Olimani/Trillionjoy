<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

/** Sends through the cPanel mailbox over authenticated SMTP (PHPMailer). */
final class PhpMailerTransport implements MailTransport
{
    public function __construct(private Config $config)
    {
    }

    public function newMailer(): PHPMailer
    {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host = (string) $this->config->get('smtp.host');
        $m->Port = (int) $this->config->get('smtp.port');
        $secure = (string) $this->config->get('smtp.secure');
        $m->SMTPSecure = $secure === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : ($secure === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : '');
        $m->SMTPAutoTLS = $secure !== '';
        $m->SMTPAuth = $this->config->get('smtp.auth', true) === true;
        $m->Username = (string) $this->config->get('smtp.user');
        $m->Password = (string) $this->config->get('smtp.pass');
        $m->Timeout = (int) $this->config->get('smtp.timeout', 10);
        // PHPMailer otherwise waits up to 300 s for a mail server that stops answering mid-conversation.
        $m->getSMTPInstance()->Timelimit = max(5, 3 * $m->Timeout);
        $m->SMTPKeepAlive = false;
        $m->SMTPDebug = SMTP::DEBUG_OFF;
        $m->CharSet = PHPMailer::CHARSET_UTF8;
        $m->XMailer = ' '; // do not advertise the library version
        return $m;
    }

    public function send(EmailMessage $msg): void
    {
        $m = $this->newMailer();
        $m->setFrom((string) $this->config->get('mail.from'), (string) $this->config->get('mail.from_name'), false);
        foreach ($msg->to as $to) {
            $m->addAddress($to);
        }
        $m->addReplyTo($msg->replyTo, $msg->replyToName);
        $m->MessageID = $msg->messageId;
        $m->Subject = $msg->subject;
        $m->isHTML(true);
        $m->Body = $msg->html;
        $m->AltBody = $msg->text;
        foreach ($msg->headers as $k => $v) {
            $m->addCustomHeader($k, $v);
        }
        $m->send(); // throws PHPMailer\PHPMailer\Exception on failure
    }

    /** Connects and logs in without sending anything (used by check-setup.php). */
    public function testLogin(): void
    {
        $m = $this->newMailer();
        if (!$m->smtpConnect()) {
            throw new \RuntimeException('SMTP connection or login failed');
        }
        $m->smtpClose();
    }
}
