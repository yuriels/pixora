<?php
declare(strict_types=1);

namespace Pixora;

use RuntimeException;

/**
 * 零依赖 SMTP 客户端，支持 SSL（465）、STARTTLS（587）与无加密（仅建议本地/内网中继）。
 */
final class Mailer
{
    public static function configured(): bool
    {
        $host = trim((string) Settings::get('smtp_host', ''));
        $port = (int) Settings::get('smtp_port', 465);
        $secure = (string) Settings::get('smtp_secure', 'ssl');
        $from = trim((string) Settings::get('smtp_from_email', ''));
        return $host !== ''
            && $port >= 1 && $port <= 65535
            && in_array($secure, ['ssl', 'tls', 'none'], true)
            && self::isEmail($from);
    }

    public static function send(string $toEmail, string $subject, string $text, string $toName = ''): void
    {
        if (!self::configured()) {
            throw new RuntimeException('SMTP 尚未配置完整。');
        }
        $toEmail = trim($toEmail);
        if (!self::isEmail($toEmail)) {
            throw new RuntimeException('收件邮箱格式不正确。');
        }
        $host = trim((string) Settings::get('smtp_host', ''));
        if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
            throw new RuntimeException('SMTP 服务器地址格式不正确。');
        }
        $port = (int) Settings::get('smtp_port', 465);
        $secure = (string) Settings::get('smtp_secure', 'ssl');
        $username = trim((string) Settings::get('smtp_username', ''));
        $password = (string) Settings::get('smtp_password', '');
        $fromEmail = trim((string) Settings::get('smtp_from_email', ''));
        $fromName = trim((string) Settings::get('smtp_from_name', ''));
        if ($fromName === '') {
            $fromName = (string) Settings::get('site_name', 'Pixora');
        }

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'SNI_enabled' => true,
            ],
        ]);
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($fp)) {
            throw new RuntimeException('无法连接 SMTP 服务器（' . ($errstr !== '' ? $errstr : '连接超时') . '）。');
        }
        stream_set_timeout($fp, 15);
        stream_set_blocking($fp, true);

        try {
            self::expect($fp, [220], '连接问候');
            $domain = (string) (parse_url(base_url(), PHP_URL_HOST) ?: 'localhost');
            $domain = preg_replace('/[^A-Za-z0-9.\-]/', '', $domain) ?: 'localhost';
            $ehlo = self::command($fp, 'EHLO ' . $domain, [250], 'EHLO');

            if ($secure === 'tls') {
                if (stripos($ehlo, 'STARTTLS') === false) {
                    throw new RuntimeException('SMTP 服务器未提供 STARTTLS 支持。');
                }
                self::command($fp, 'STARTTLS', [220], 'STARTTLS');
                $crypto = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                    $crypto |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
                }
                if (!@stream_socket_enable_crypto($fp, true, $crypto)) {
                    throw new RuntimeException('SMTP STARTTLS 握手失败。');
                }
                $ehlo = self::command($fp, 'EHLO ' . $domain, [250], 'STARTTLS 后 EHLO');
            }

            if ($username !== '') {
                $usePlain = preg_match('/\bAUTH\b[^\n]*\bPLAIN\b/i', $ehlo) && !preg_match('/\bAUTH\b[^\n]*\bLOGIN\b/i', $ehlo);
                if ($usePlain) {
                    self::command($fp, 'AUTH PLAIN ' . base64_encode("\0" . $username . "\0" . $password), [235], 'SMTP 认证');
                } else {
                    self::command($fp, 'AUTH LOGIN', [334], 'SMTP 认证');
                    self::command($fp, base64_encode($username), [334], 'SMTP 用户名');
                    self::command($fp, base64_encode($password), [235], 'SMTP 密码');
                }
            }

            self::command($fp, 'MAIL FROM:<' . $fromEmail . '>', [250], 'MAIL FROM');
            self::command($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251], 'RCPT TO');
            self::command($fp, 'DATA', [354], 'DATA');

            $subject = str_replace(["\r", "\n"], ' ', $subject);
            $fromHeader = self::encodeName($fromName) . ' <' . $fromEmail . '>';
            $toHeader = $toName !== '' ? self::encodeName($toName) . ' <' . $toEmail . '>' : '<' . $toEmail . '>';
            $messageId = bin2hex(random_bytes(12)) . '@' . $domain;
            $headers = [
                'Date: ' . date('r'),
                'From: ' . $fromHeader,
                'To: ' . $toHeader,
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
                'Message-ID: <' . $messageId . '>',
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            $normalized = preg_replace("/\r\n|\r|\n/", "\r\n", $text) ?? $text;
            $body = rtrim(chunk_split(base64_encode($normalized), 76, "\r\n"));
            $data = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.\r\n";
            self::write($fp, $data);
            self::expect($fp, [250], '发送邮件正文');

            @fwrite($fp, "QUIT\r\n");
            @fgets($fp, 4096);
            @fclose($fp);
        } catch (\Throwable $e) {
            if (is_resource($fp)) {
                @fclose($fp);
            }
            throw $e instanceof RuntimeException ? $e : new RuntimeException('邮件发送失败：' . $e->getMessage(), 0, $e);
        }
    }

    public static function isEmail(string $email): bool
    {
        return $email !== '' && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $email);
    }

    private static function encodeName(string $name): string
    {
        $name = str_replace(["\r", "\n", '"'], '', $name);
        if ($name === '') {
            return '';
        }
        if (preg_match('/^[\x20-\x7E]+$/', $name) && !preg_match('/[<>@,;:\\\\]/', $name)) {
            return '"' . addcslashes($name, '\\"') . '"';
        }
        return '=?UTF-8?B?' . base64_encode($name) . '?=';
    }

    private static function command($fp, string $line, array $codes, string $context): string
    {
        self::write($fp, $line . "\r\n");
        return self::expect($fp, $codes, $context);
    }

    private static function write($fp, string $data): void
    {
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $chunk = @fwrite($fp, substr($data, $written));
            if ($chunk === false || $chunk === 0) {
                throw new RuntimeException('SMTP 连接中断，写入失败。');
            }
            $written += $chunk;
        }
    }

    /**
     * @return string 多行响应的完整文本
     */
    private static function expect($fp, array $codes, string $context): string
    {
        $lines = [];
        $code = 0;
        while (true) {
            $line = @fgets($fp, 4096);
            if ($line === false) {
                $meta = stream_get_meta_data($fp);
                throw new RuntimeException('SMTP ' . $context . ' 超时或连接已关闭' . (!empty($meta['timed_out']) ? '（超时）' : '') . '。');
            }
            $lines[] = rtrim($line, "\r\n");
            if (strlen($line) >= 3 && ctype_digit(substr($line, 0, 3))) {
                $code = (int) substr($line, 0, 3);
                if (strlen($line) < 4 || $line[3] !== '-') {
                    break;
                }
            }
            if (count($lines) > 200) {
                throw new RuntimeException('SMTP ' . $context . ' 响应过长。');
            }
        }
        if (!in_array($code, $codes, true)) {
            $detail = trim(implode(' ', array_slice($lines, 0, 3)));
            throw new RuntimeException('SMTP ' . $context . ' 失败（' . ($code ?: '未知响应') . '）：' . mb_substr($detail, 0, 200, 'UTF-8'));
        }
        return implode("\n", $lines);
    }
}
