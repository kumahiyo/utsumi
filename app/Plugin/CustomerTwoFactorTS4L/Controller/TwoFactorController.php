<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Controller;

use Eccube\Controller\AbstractController;
use Eccube\Entity\Customer;
use Plugin\CustomerTwoFactorTS4L\Form\Type\VerifyType;
use Plugin\CustomerTwoFactorTS4L\Service\TwoFactorService;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

class TwoFactorController extends AbstractController
{
    public const FLASH_SUCCESS = 'ctf_ts4_l.success';
    public const FLASH_ERROR = 'ctf_ts4_l.error';

    /** @var TwoFactorService */
    private $twoFactorService;

    public function __construct(TwoFactorService $twoFactorService)
    {
        $this->twoFactorService = $twoFactorService;
    }

    /**
     * 認証コードの入力.
     *
     * @Route("/mypage/two_factor", name="customer_two_factor_ts4_l_verify", methods={"GET", "POST"})
     *
     * @Template("@CustomerTwoFactorTS4L/default/verify.twig")
     */
    public function verify(Request $request)
    {
        $Customer = $this->getUser();
        if (!$Customer instanceof Customer) {
            return $this->redirectToRoute('mypage_login');
        }

        $service = $this->twoFactorService;
        if (!$service->isRequiredFor($Customer) || $service->isVerified($Customer, $request)) {
            $target = $service->popTargetPath();

            return $this->redirect($target !== null ? $target : $this->generateUrl('mypage'));
        }

        $Status = $service->getStatus($Customer, true);
        $form = $this->createForm(VerifyType::class, null, [
            'allow_trust' => $service->isTrustedDeviceEnabled(),
        ]);

        $errors = [];
        $lockRemaining = $service->getLockRemaining($Status);

        if ($request->isMethod('POST') && $lockRemaining === 0) {
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {
                $result = $service->verifyCode($Customer, (string) $form->get('code')->getData());

                if ($result === TwoFactorService::RESULT_OK) {
                    // ログイン状態を引き継いだまま、セッションIDを作り直す(セッション固定攻撃の対策)
                    $request->getSession()->migrate(true);
                    $service->markVerified($Customer);
                    log_info('[CustomerTwoFactorTS4L] 二段階認証が済みました', ['customer_id' => $Customer->getId()]);

                    $target = $service->popTargetPath();
                    $response = $this->redirect($target !== null ? $target : $this->generateUrl('mypage'));
                    if ($form->has('trust') && $form->get('trust')->getData()) {
                        $response->headers->setCookie($service->createTrustedDevice($Customer, $request));
                    }

                    return $response;
                }
                if ($result === TwoFactorService::RESULT_INVALID) {
                    $errors[] = trans('customer_two_factor_ts4_l.verify.invalid', ['%count%' => $service->getRemainingAttempts($Status)]);
                } elseif ($result === TwoFactorService::RESULT_EXPIRED) {
                    $errors[] = trans('customer_two_factor_ts4_l.verify.expired');
                } else {
                    $lockRemaining = $service->getLockRemaining($Status);
                }
            }
        } elseif ($request->isMethod('GET') && $lockRemaining === 0
            && !$service->hasActiveCode($Status) && $service->getResendWait($Status) === 0) {
            // 有効なコードがなければ、画面を開いたときに送る
            if (!$service->issueCode($Customer)) {
                $errors[] = trans('customer_two_factor_ts4_l.verify.send_failed');
            }
        }

        return [
            'form' => $form->createView(),
            'errors' => $errors,
            'masked_email' => $this->maskEmail((string) $Customer->getEmail()),
            'lock_remaining_minutes' => (int) ceil($lockRemaining / 60),
            'resend_wait' => $service->getResendWait($Status),
            'code_lifetime' => $service->getConfig()->getCodeLifetime(),
            'trusted_days' => $service->getConfig()->getTrustedDays(),
        ];
    }

    /**
     * 認証コードの再送信.
     *
     * @Route("/mypage/two_factor/resend", name="customer_two_factor_ts4_l_resend", methods={"POST"})
     */
    public function resend(Request $request)
    {
        $Customer = $this->getUser();
        if (!$Customer instanceof Customer) {
            return $this->redirectToRoute('mypage_login');
        }

        if (!$this->isCsrfTokenValid('customer_two_factor_ts4_l_resend', (string) $request->request->get('_token'))) {
            $this->addFlash(self::FLASH_ERROR, trans('customer_two_factor_ts4_l.common.invalid_request'));

            return $this->redirectToRoute('customer_two_factor_ts4_l_verify');
        }

        $service = $this->twoFactorService;
        $Status = $service->getStatus($Customer, true);

        if ($service->getLockRemaining($Status) > 0) {
            // ロック中であることは、入力画面に表示する
        } elseif (($wait = $service->getResendWait($Status)) > 0) {
            $this->addFlash(self::FLASH_ERROR, trans('customer_two_factor_ts4_l.verify.resend_wait', ['%seconds%' => $wait]));
        } elseif ($service->issueCode($Customer)) {
            $this->addFlash(self::FLASH_SUCCESS, trans('customer_two_factor_ts4_l.verify.resent'));
        } else {
            $this->addFlash(self::FLASH_ERROR, trans('customer_two_factor_ts4_l.verify.send_failed'));
        }

        return $this->redirectToRoute('customer_two_factor_ts4_l_verify');
    }

    /**
     * マイページの「二段階認証」(会員が任意に有効化する設定のときだけ).
     *
     * @Route("/mypage/two_factor/setting", name="customer_two_factor_ts4_l_setting", methods={"GET", "POST"})
     *
     * @Template("@CustomerTwoFactorTS4L/default/setting.twig")
     */
    public function setting(Request $request)
    {
        $Customer = $this->getUser();
        if (!$Customer instanceof Customer) {
            return $this->redirectToRoute('mypage_login');
        }

        $service = $this->twoFactorService;
        $Config = $service->getConfig();
        if ($Config->isRequiredMode()) {
            // 全会員に必須の設定では、会員が切り替える画面はない
            throw new NotFoundHttpException();
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('customer_two_factor_ts4_l_setting', (string) $request->request->get('_token'))) {
                $this->addFlash(self::FLASH_ERROR, trans('customer_two_factor_ts4_l.common.invalid_request'));

                return $this->redirectToRoute('customer_two_factor_ts4_l_setting');
            }

            $enabled = $request->request->get('enabled') === '1';
            $service->setEnabled($Customer, $enabled);
            if ($enabled) {
                // 設定を変えている今のセッションは、認証が済んでいるものとする
                $service->markVerified($Customer);
                $this->addFlash(self::FLASH_SUCCESS, trans('customer_two_factor_ts4_l.setting.enabled_message'));
            } else {
                $this->addFlash(self::FLASH_SUCCESS, trans('customer_two_factor_ts4_l.setting.disabled_message'));
            }
            log_info('[CustomerTwoFactorTS4L] 会員が二段階認証を切り替えました', ['customer_id' => $Customer->getId(), 'enabled' => $enabled]);

            return $this->redirectToRoute('customer_two_factor_ts4_l_setting');
        }

        return [
            'is_enabled' => $service->isRequiredFor($Customer),
            'trusted_devices' => $service->countTrustedDevices($Customer),
        ];
    }

    /**
     * 画面に表示するメールアドレス(一部を * にする). 例: ab****@example.com
     */
    private function maskEmail(string $email): string
    {
        $pos = strrpos($email, '@');
        if ($pos === false) {
            return $email;
        }
        $local = substr($email, 0, $pos);
        $length = mb_strlen($local);
        $visible = mb_substr($local, 0, min(2, max(1, $length - 1)));

        return $visible.str_repeat('*', max(3, $length - mb_strlen($visible))).substr($email, $pos);
    }
}
