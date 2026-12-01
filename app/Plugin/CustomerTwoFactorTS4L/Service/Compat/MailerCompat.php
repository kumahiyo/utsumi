<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Service\Compat;

use Eccube\Common\EccubeConfig;
use Eccube\Service\MailService;

/**
 * EC-CUBE のバージョンによるメール送信の違いを吸収する.
 * - Symfony Mailer(MailerInterface / Email)
 * - SwiftMailer(\Swift_Mailer / \Swift_Message)
 * 存在するほうを使う.
 */
class MailerCompat
{
    /** @var object|null Symfony\Component\Mailer\MailerInterface */
    private $symfonyMailer;

    /** @var object|null \Swift_Mailer */
    private $swiftMailer;

    /** @var MailService */
    private $mailService;

    /** @var EccubeConfig */
    private $eccubeConfig;

    /**
     * $symfonyMailer / $swiftMailer は、存在する方だけが Resource/config/services.yaml で渡される.
     */
    public function __construct(MailService $mailService, EccubeConfig $eccubeConfig, $symfonyMailer = null, $swiftMailer = null)
    {
        $this->mailService = $mailService;
        $this->eccubeConfig = $eccubeConfig;
        $this->symfonyMailer = $symfonyMailer;
        $this->swiftMailer = $swiftMailer;
    }

    /**
     * @param array{
     *     from_email: string, from_name: string, to: string, subject: string, text: string, html: ?string,
     *     reply_to: ?string, return_path: ?string, bcc: ?string
     * } $mail
     *
     * @return bool 送信できたか(送信に失敗した場合はログに記録して false を返す)
     */
    public function send(array $mail): bool
    {
        if ($this->symfonyMailer !== null) {
            return $this->sendWithSymfonyMailer($mail);
        }
        if ($this->swiftMailer !== null) {
            return $this->sendWithSwiftMailer($mail);
        }

        throw new \LogicException('メールの送信に使うサービスが見つかりません.');
    }

    private function sendWithSymfonyMailer(array $mail): bool
    {
        $message = (new \Symfony\Component\Mime\Email())
            ->subject($mail['subject'])
            ->from(new \Symfony\Component\Mime\Address($mail['from_email'], $mail['from_name']))
            ->to($this->symfonyAddress($mail['to']))
            ->text($mail['text']);
        if (!empty($mail['html'])) {
            $message->html($mail['html']);
        }
        if (!empty($mail['reply_to'])) {
            $message->replyTo($mail['reply_to']);
        }
        if (!empty($mail['return_path'])) {
            $message->returnPath($mail['return_path']);
        }
        if (!empty($mail['bcc'])) {
            $message->bcc($mail['bcc']);
        }

        try {
            $this->symfonyMailer->send($message);

            return true;
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface $e) {
            log_critical('[CustomerTwoFactorTS4L] メールを送信できませんでした: '.$e->getMessage());

            return false;
        }
    }

    /**
     * RFC に違反するメールアドレス(例: ドットが連続する携帯キャリアのアドレス)を、本体と同じ方法で扱う.
     * 本体に MailService::convertRFCViolatingEmail があればそれを使い、なければ同じ処理を行う.
     */
    private function symfonyAddress(string $email): \Symfony\Component\Mime\Address
    {
        if ($this->mailService !== null && method_exists($this->mailService, 'convertRFCViolatingEmail')) {
            return $this->mailService->convertRFCViolatingEmail($email);
        }
        if ($this->eccubeConfig->has('eccube_rfc_email_check') && $this->eccubeConfig->get('eccube_rfc_email_check')) {
            return new \Symfony\Component\Mime\Address($email);
        }

        // 本体(MailService::convertRFCViolatingEmail)と同じ判定
        $wsp = '[\x20\x09]';
        $vchar = '[\x21-\x7e]';
        $quoted_pair = "\\\\(?:$vchar|$wsp)";
        $qtext = '[\x21\x23-\x5b\x5d-\x7e]';
        $qcontent = "(?:$qtext|$quoted_pair)";
        $quoted_string = "\"$qcontent*\"";
        $atext = '[a-zA-Z0-9!#$%&\'*+\-\/\=?^_`{|}~]';
        $dot_atom = "$atext+(?:[.]$atext+)*";
        $local_part = "(?:$dot_atom|$quoted_string)";
        $addr_spec = "{$local_part}[@]$dot_atom";
        if (!preg_match("/\A{$addr_spec}\z/", $email)) {
            $email = preg_replace('/^(.*)@(.*)$/', '"$1"@$2', $email);
        }

        return new \Symfony\Component\Mime\Address($email);
    }

    private function sendWithSwiftMailer(array $mail): bool
    {
        $message = (new \Swift_Message())
            ->setSubject($mail['subject'])
            ->setFrom([$mail['from_email'] => $mail['from_name']])
            ->setTo([$mail['to']])
            ->setBody($mail['text']);
        if (!empty($mail['html'])) {
            $message->addPart($mail['html'], 'text/html');
        }
        if (!empty($mail['reply_to'])) {
            $message->setReplyTo($mail['reply_to']);
        }
        if (!empty($mail['return_path'])) {
            $message->setReturnPath($mail['return_path']);
        }
        if (!empty($mail['bcc'])) {
            $message->setBcc($mail['bcc']);
        }

        try {
            $count = $this->swiftMailer->send($message);
        } catch (\Swift_TransportException $e) {
            log_critical('[CustomerTwoFactorTS4L] メールを送信できませんでした: '.$e->getMessage());

            return false;
        }
        if (!$count) {
            log_critical('[CustomerTwoFactorTS4L] メールを送信できませんでした', ['subject' => $mail['subject']]);

            return false;
        }

        return true;
    }
}
