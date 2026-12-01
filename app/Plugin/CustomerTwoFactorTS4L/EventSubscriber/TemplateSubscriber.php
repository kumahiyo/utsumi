<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\EventSubscriber;

use Eccube\Entity\Customer;
use Eccube\Event\TemplateEvent;
use Plugin\CustomerTwoFactorTS4L\Service\TwoFactorService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * 本体の画面に、このプラグインの表示を差し込む.
 * - マイページのメニュー(任意に有効化する設定のとき): 「二段階認証」
 * - 管理画面の会員編集: 二段階認証の状態とリセットのボタン
 */
class TemplateSubscriber implements EventSubscriberInterface
{
    /** @var TwoFactorService */
    private $twoFactorService;

    public function __construct(TwoFactorService $twoFactorService)
    {
        $this->twoFactorService = $twoFactorService;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'Mypage/navi.twig' => 'onMypageNavi',
            '@admin/Customer/edit.twig' => 'onAdminCustomerEdit',
        ];
    }

    public function onMypageNavi(TemplateEvent $event): void
    {
        // 全会員に必須の設定では、会員が切り替える画面がないため、メニューにも出さない
        $event->setParameter('ctf_ts4_l_show_setting', !$this->twoFactorService->getConfig()->isRequiredMode());

        $item = "{{ include('@CustomerTwoFactorTS4L/default/mypage_navi_item.twig', ignore_missing = true) }}\n";
        $source = $event->getSource();

        // 「退会手続き」の前に入れる. 見つからない場合(デザインを変えている場合)は、メニューの最後に入れる
        $pattern = '/(<li[^>]*>\s*<a[^>]*href="\{\{\s*url\(\'mypage_withdraw\'\)\s*\}\}")/';
        if (preg_match($pattern, $source)) {
            $source = preg_replace($pattern, addcslashes($item, '\\$').'$1', $source, 1);
        } elseif (strpos($source, '</ul>') !== false) {
            $source = preg_replace('#</ul>#', addcslashes($item, '\\$').'</ul>', $source, 1);
        } else {
            return;
        }
        $event->setSource($source);
    }

    public function onAdminCustomerEdit(TemplateEvent $event): void
    {
        $Customer = $event->hasParameter('Customer') ? $event->getParameter('Customer') : null;
        if (!$Customer instanceof Customer || !$Customer->getId()) {
            return;
        }

        $service = $this->twoFactorService;
        $Status = $service->getStatus($Customer);
        $lockUntil = $Status !== null ? $Status->getLockUntil() : null;
        $event->setParameter('ctf_ts4_l', [
            'required_mode' => $service->getConfig()->isRequiredMode(),
            'enabled' => $service->isRequiredFor($Customer),
            'locked' => $lockUntil !== null && $lockUntil > new \DateTime(),
            'lock_until' => $lockUntil,
            'failed_count' => $Status !== null ? $Status->getFailedCount() : 0,
            'trusted_devices' => $service->countTrustedDevices($Customer),
            'has_record' => $Status !== null,
        ]);

        // 「ショップ用メモ」のカードの前に入れる. 見つからない場合は、ページの下に JavaScript で追加する
        $card = "{{ include('@CustomerTwoFactorTS4L/admin/customer_edit_card.twig') }}\n";
        $source = $event->getSource();
        $memoPos = strpos($source, 'tooltip.customer.shop_memo');
        $cardPos = $memoPos !== false ? strrpos(substr($source, 0, $memoPos), '<div class="card rounded border-0 mb-4">') : false;
        if ($cardPos !== false) {
            $event->setSource(substr($source, 0, $cardPos).$card.substr($source, $cardPos));
        } else {
            $event->addSnippet('@CustomerTwoFactorTS4L/admin/customer_edit_card_fallback.twig');
        }

        // リセットのフォームは、会員情報のフォームの外に出す
        $event->addSnippet('@CustomerTwoFactorTS4L/admin/customer_reset_form.twig');
    }
}
