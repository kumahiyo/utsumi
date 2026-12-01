<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Service;

use Eccube\Entity\Customer;
use Eccube\Entity\MailTemplate;
use Eccube\Repository\BaseInfoRepository;
use Eccube\Repository\MailTemplateRepository;
use Plugin\CustomerTwoFactorTS4L\Service\Compat\MailerCompat;
use Twig\Environment;

/**
 * 認証コードのメールを送る.
 * 文面と件名は「設定 > 店舗設定 > メール設定」で編集できる(有効化のときに登録する).
 */
class TwoFactorMailService
{
    /** 認証コードのメール */
    public const TEMPLATE_CODE = 'CustomerTwoFactorTS4L/Resource/template/Mail/two_factor_code.twig';

    /**
     * 有効化のときに登録するメールテンプレート(ファイル名 => [名前, 件名]).
     */
    public const TEMPLATES = [
        self::TEMPLATE_CODE => ['会員ログイン 認証コード通知メール', 'ログイン認証コードのお知らせ'],
    ];

    /** @var MailerCompat */
    private $mailer;

    /** @var MailTemplateRepository */
    private $mailTemplateRepository;

    /** @var BaseInfoRepository */
    private $baseInfoRepository;

    /** @var Environment */
    private $twig;

    public function __construct(
        MailerCompat $mailer,
        MailTemplateRepository $mailTemplateRepository,
        BaseInfoRepository $baseInfoRepository,
        Environment $twig
    ) {
        $this->mailer = $mailer;
        $this->mailTemplateRepository = $mailTemplateRepository;
        $this->baseInfoRepository = $baseInfoRepository;
        $this->twig = $twig;
    }

    /**
     * @return MailTemplate|null
     */
    public function findTemplate(string $fileName)
    {
        return $this->mailTemplateRepository->findOneBy(['file_name' => $fileName]);
    }

    /**
     * @return bool 送信できたか
     */
    public function sendCode(Customer $Customer, string $code, \DateTime $expire, int $minutes): bool
    {
        $BaseInfo = $this->baseInfoRepository->get();

        $fileName = self::TEMPLATE_CODE;
        $subject = self::TEMPLATES[self::TEMPLATE_CODE][1];
        $MailTemplate = $this->findTemplate(self::TEMPLATE_CODE);
        if ($MailTemplate !== null && $MailTemplate->getMailSubject()) {
            $subject = $MailTemplate->getMailSubject();
        }

        $context = [
            'Customer' => $Customer,
            'BaseInfo' => $BaseInfo,
            'code' => $code,
            'expire_date' => $expire,
            'expire_minutes' => $minutes,
        ];

        $html = null;
        $htmlFileName = preg_replace('/\.twig$/', '.html.twig', $fileName);
        if ($this->twig->getLoader()->exists($htmlFileName)) {
            $html = $this->twig->render($htmlFileName, $context);
        }

        // 認証コードは本人だけに届ける(ショップへの BCC は付けない)
        return $this->mailer->send([
            'from_email' => $BaseInfo->getEmail01(),
            'from_name' => $BaseInfo->getShopName(),
            'to' => $Customer->getEmail(),
            'subject' => '['.$BaseInfo->getShopName().'] '.$subject,
            'text' => $this->twig->render($fileName, $context),
            'html' => $html,
            'reply_to' => $BaseInfo->getEmail03(),
            'return_path' => $BaseInfo->getEmail04(),
            'bcc' => null,
        ]);
    }
}
