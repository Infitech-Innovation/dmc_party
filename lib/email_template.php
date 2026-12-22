<?php
declare(strict_types=1);

function dmc_email_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dmc_email_template(\PHPMailer\PHPMailer\PHPMailer $mail, string $section, string $title, string $content): string
{
    $logoPath = __DIR__ . '/../img/DMC LOGO.jpg';
    $logo = '<strong style="font-size:20px;color:#003297;">DMC Party</strong>';
    if (is_file($logoPath)) {
        $mail->addEmbeddedImage($logoPath, 'dmc-logo', 'dmc-logo.jpg');
        $logo = '<img src="cid:dmc-logo" alt="DMC Party" width="110" style="display:block;width:110px;height:auto;border:0;">';
    }

    return '<!doctype html><html lang="en"><body style="margin:0;padding:0;background-color:#f2f5fa;font-family:Arial,Helvetica,sans-serif;color:#202a3b;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color:#f2f5fa;"><tr><td align="center" style="padding:0;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:600px;background-color:#ffffff;">'
        . '<tr><td style="padding:24px 32px;border-top:6px solid #003297;">' . $logo . '</td></tr>'
        . '<tr><td style="padding:0 32px 32px;">'
        . '<p style="margin:0 0 12px;color:#653432;font-size:13px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;">' . dmc_email_escape($section) . '</p>'
        . '<h1 style="margin:0 0 20px;color:#003297;font-size:26px;line-height:1.25;">' . dmc_email_escape($title) . '</h1>'
        . $content
        . '</td></tr><tr><td style="background-color:#003297;padding:16px 32px;color:#ffffff;font-size:12px;line-height:1.5;">Democratic Movement for Change</td></tr>'
        . '</table></td></tr></table></body></html>';
}
