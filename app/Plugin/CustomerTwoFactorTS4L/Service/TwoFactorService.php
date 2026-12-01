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

use Doctrine\ORM\EntityManagerInterface;
use Eccube\Common\EccubeConfig;
use Eccube\Entity\Customer;
use Plugin\CustomerTwoFactorTS4L\Entity\Config;
use Plugin\CustomerTwoFactorTS4L\Entity\CustomerStatus;
use Plugin\CustomerTwoFactorTS4L\Entity\TrustedDevice;
use Plugin\CustomerTwoFactorTS4L\Repository\ConfigRepository;
use Plugin\CustomerTwoFactorTS4L\Repository\CustomerStatusRepository;
use Plugin\CustomerTwoFactorTS4L\Repository\TrustedDeviceRepository;
use Plugin\CustomerTwoFactorTS4L\Service\Compat\SymfonyCompat;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * 二段階認証(メールの認証コード)の状態を扱う.
 */
class TwoFactorService
{
    /** セッション: 二段階認証が済んだ会員ID */
    public const SESSION_VERIFIED = 'plugin.ctf_ts4_l.verified';

    /** セッション: 認証が済んだあとに戻るページ */
    public const SESSION_TARGET_PATH = 'plugin.ctf_ts4_l.target_path';

    /** 端末を記憶する Cookie */
    public const COOKIE_NAME = 'eccube_ctf_ts4_l_trust';

    public const CODE_LENGTH = 6;

    public const RESULT_OK = 'ok';
    public const RESULT_INVALID = 'invalid';
    public const RESULT_EXPIRED = 'expired';
    public const RESULT_LOCKED = 'locked';

    /** @var EntityManagerInterface */
    private $entityManager;

    /** @var ConfigRepository */
    private $configRepository;

    /** @var CustomerStatusRepository */
    private $customerStatusRepository;

    /** @var TrustedDeviceRepository */
    private $trustedDeviceRepository;

    /** @var TwoFactorMailService */
    private $mailService;

    /** @var RequestStack */
    private $requestStack;

    /** @var EccubeConfig */
    private $eccubeConfig;

    /** @var Config|null 同じリクエストの中では、設定を一度だけ読む */
    private $config;

    public function __construct(
        EntityManagerInterface $entityManager,
        ConfigRepository $configRepository,
        CustomerStatusRepository $customerStatusRepository,
        TrustedDeviceRepository $trustedDeviceRepository,
        TwoFactorMailService $mailService,
        RequestStack $requestStack,
        EccubeConfig $eccubeConfig
    ) {
        $this->entityManager = $entityManager;
        $this->configRepository = $configRepository;
        $this->customerStatusRepository = $customerStatusRepository;
        $this->trustedDeviceRepository = $trustedDeviceRepository;
        $this->mailService = $mailService;
        $this->requestStack = $requestStack;
        $this->eccubeConfig = $eccubeConfig;
    }

    public function getConfig(): Config
    {
        if ($this->config === null) {
            $this->config = $this->configRepository->get();
        }

        return $this->config;
    }

    /**
     * この会員のログインに二段階認証が必要か.
     */
    public function isRequiredFor(Customer $Customer): bool
    {
        if ($this->getConfig()->isRequiredMode()) {
            return true;
        }

        $Status = $this->getStatus($Customer);

        return $Status !== null && $Status->isEnabled();
    }

    /**
     * @return CustomerStatus|null
     */
    public function getStatus(Customer $Customer, bool $create = false)
    {
        $Status = $this->customerStatusRepository->findByCustomer($Customer);
        if ($Status === null && $create) {
            $Status = (new CustomerStatus())->setCustomer($Customer);
            $this->entityManager->persist($Status);
            $this->entityManager->flush();
        }

        return $Status;
    }

    /**
     * 現在のセッションで二段階認証が済んでいるか. 記憶した端末であれば、セッションを認証済みにする.
     */
    public function isVerified(Customer $Customer, ?Request $request = null): bool
    {
        $session = $this->getSession();
        if ($session !== null && $session->get(self::SESSION_VERIFIED) === $Customer->getId()) {
            return true;
        }

        if ($request !== null && $this->isTrustedDevice($Customer, $request)) {
            $this->markVerified($Customer);
            log_info('[CustomerTwoFactorTS4L] 記憶した端末のため、認証コードの入力を省略しました', ['customer_id' => $Customer->getId()]);

            return true;
        }

        return false;
    }

    public function markVerified(Customer $Customer): void
    {
        $session = $this->getSession();
        if ($session !== null) {
            $session->set(self::SESSION_VERIFIED, $Customer->getId());
        }
    }

    // ---------------------------------------------------------------- 認証コード

    public function hasActiveCode(CustomerStatus $Status): bool
    {
        return $Status->getCodeHash() !== null
            && $Status->getCodeExpireDate() !== null
            && $Status->getCodeExpireDate() > $this->now();
    }

    /**
     * 再送信できるまでの残り秒数(0 なら送信できる).
     */
    public function getResendWait(CustomerStatus $Status): int
    {
        $sent = $Status->getCodeSentDate();
        if ($sent === null) {
            return 0;
        }
        $wait = $sent->getTimestamp() + $this->getConfig()->getResendInterval() - $this->now()->getTimestamp();

        return max(0, $wait);
    }

    /**
     * ロック中なら解除までの残り秒数、ロックされていなければ 0.
     * ロックの時間が過ぎていれば、失敗回数を 0 に戻す.
     */
    public function getLockRemaining(CustomerStatus $Status): int
    {
        $until = $Status->getLockUntil();
        if ($until === null) {
            return 0;
        }
        $remaining = $until->getTimestamp() - $this->now()->getTimestamp();
        if ($remaining > 0) {
            return $remaining;
        }

        $Status->setLockUntil(null)->setFailedCount(0);
        $this->entityManager->flush();

        return 0;
    }

    /**
     * 認証コードを発行し、会員のメールアドレスに送る.
     *
     * @return bool メールを送信できたか
     */
    public function issueCode(Customer $Customer): bool
    {
        $Config = $this->getConfig();
        $Status = $this->getStatus($Customer, true);

        $code = str_pad((string) random_int(0, (int) pow(10, self::CODE_LENGTH) - 1), self::CODE_LENGTH, '0', STR_PAD_LEFT);
        $now = $this->now();
        $expire = (clone $now)->modify('+'.$Config->getCodeLifetime().' minutes');

        $Status
            ->setCodeHash($this->hashCode($Customer, $code))
            ->setCodeExpireDate($expire)
            ->setCodeSentDate($now);
        $this->entityManager->flush();

        $sent = $this->mailService->sendCode($Customer, $code, $expire, $Config->getCodeLifetime());
        log_info('[CustomerTwoFactorTS4L] 認証コードを発行しました', ['customer_id' => $Customer->getId(), 'mail_sent' => $sent]);

        return $sent;
    }

    /**
     * 入力された認証コードを確かめる.
     *
     * @return string self::RESULT_*
     */
    public function verifyCode(Customer $Customer, string $input): string
    {
        $Config = $this->getConfig();
        $Status = $this->getStatus($Customer, true);

        if ($this->getLockRemaining($Status) > 0) {
            return self::RESULT_LOCKED;
        }
        if (!$this->hasActiveCode($Status)) {
            return self::RESULT_EXPIRED;
        }

        // 全角の数字・空白・ハイフンが混ざっていても受け付ける
        $input = preg_replace('/[\s\-ー－]+/u', '', mb_convert_kana($input, 'ns'));
        if (hash_equals((string) $Status->getCodeHash(), $this->hashCode($Customer, $input))) {
            $Status->clearCode()->setFailedCount(0)->setLockUntil(null);
            $this->entityManager->flush();

            return self::RESULT_OK;
        }

        $failed = $Status->getFailedCount() + 1;
        $Status->setFailedCount($failed);
        if ($failed >= $Config->getMaxAttempts()) {
            // ロックし、発行中のコードも使えなくする
            $Status
                ->setLockUntil($this->now()->modify('+'.$Config->getLockMinutes().' minutes'))
                ->clearCode();
            $this->entityManager->flush();
            log_info('[CustomerTwoFactorTS4L] 認証コードの入力に続けて失敗したため、ロックしました', ['customer_id' => $Customer->getId()]);

            return self::RESULT_LOCKED;
        }
        $this->entityManager->flush();

        return self::RESULT_INVALID;
    }

    public function getRemainingAttempts(CustomerStatus $Status): int
    {
        return max(0, $this->getConfig()->getMaxAttempts() - $Status->getFailedCount());
    }

    // ---------------------------------------------------------------- 記憶した端末

    public function isTrustedDeviceEnabled(): bool
    {
        return $this->getConfig()->getTrustedDays() > 0;
    }

    public function isTrustedDevice(Customer $Customer, Request $request): bool
    {
        if (!$this->isTrustedDeviceEnabled()) {
            return false;
        }
        $parsed = $this->parseCookie($request->cookies->get(self::COOKIE_NAME));
        if ($parsed === null || $parsed[0] !== (int) $Customer->getId()) {
            return false;
        }

        return $this->trustedDeviceRepository->findValid($Customer, hash('sha256', $parsed[1]), $this->now()) !== null;
    }

    /**
     * 端末を記憶し、レスポンスに付ける Cookie を返す.
     */
    public function createTrustedDevice(Customer $Customer, Request $request): Cookie
    {
        $raw = bin2hex(random_bytes(32));
        $now = $this->now();
        $expire = (clone $now)->modify('+'.$this->getConfig()->getTrustedDays().' days');

        $Device = (new TrustedDevice())
            ->setCustomer($Customer)
            ->setTokenHash(hash('sha256', $raw))
            ->setUserAgent($request->headers->get('User-Agent'))
            ->setCreateDate($now)
            ->setExpireDate($expire);
        $this->entityManager->persist($Device);
        $this->entityManager->flush();

        // 期限の切れた端末の記録を消しておく
        $this->trustedDeviceRepository->deleteExpired($now);

        $path = $request->getBasePath() !== '' ? $request->getBasePath() : '/';

        return SymfonyCompat::cookie(self::COOKIE_NAME, $Customer->getId().':'.$raw, $expire, $path, $request->isSecure());
    }

    public function countTrustedDevices(Customer $Customer): int
    {
        return $this->trustedDeviceRepository->countValid($Customer, $this->now());
    }

    // ---------------------------------------------------------------- 有効化・リセット

    /**
     * 会員自身による有効化・無効化. 無効にしたときは、記憶した端末も消す.
     */
    public function setEnabled(Customer $Customer, bool $enabled): void
    {
        $Status = $this->getStatus($Customer, true);
        $Status->setEnabled($enabled);
        if (!$enabled) {
            $Status->clearCode();
            $this->trustedDeviceRepository->deleteByCustomer($Customer);
        }
        $this->entityManager->flush();
    }

    /**
     * 管理画面からのリセット: 有効化の設定・ロック・発行中のコード・記憶した端末を消す.
     */
    public function reset(Customer $Customer): void
    {
        $Status = $this->getStatus($Customer);
        if ($Status !== null) {
            $this->entityManager->remove($Status);
        }
        $this->trustedDeviceRepository->deleteByCustomer($Customer);
        $this->entityManager->flush();
    }

    // ---------------------------------------------------------------- 認証後に戻るページ

    public function saveTargetPath(string $path): void
    {
        $session = $this->getSession();
        if ($session !== null && $this->isSafePath($path)) {
            $session->set(self::SESSION_TARGET_PATH, $path);
        }
    }

    public function popTargetPath(): ?string
    {
        $session = $this->getSession();
        if ($session === null) {
            return null;
        }
        $path = $session->remove(self::SESSION_TARGET_PATH);

        return is_string($path) && $this->isSafePath($path) ? $path : null;
    }

    // ---------------------------------------------------------------- 内部

    private function hashCode(Customer $Customer, string $code): string
    {
        return hash_hmac('sha256', $Customer->getId().':'.$code, (string) $this->eccubeConfig->get('eccube_auth_magic'));
    }

    /**
     * Cookie の値「会員ID:ランダムな値」を分ける.
     *
     * @param mixed $value
     *
     * @return array{0: int, 1: string}|null
     */
    private function parseCookie($value)
    {
        if (!is_string($value) || !preg_match('/\A(\d{1,10}):([0-9a-f]{64})\z/', $value, $m)) {
            return null;
        }

        return [(int) $m[1], $m[2]];
    }

    /**
     * 同じサイトの中のパスだけを許可する(別のサイトへ移動させられないように).
     */
    private function isSafePath(string $path): bool
    {
        return $path !== ''
            && $path[0] === '/'
            && strpos($path, '//') !== 0
            && strpos($path, '\\') === false
            && !preg_match('/[\x00-\x1f]/', $path);
    }

    /**
     * @return \Symfony\Component\HttpFoundation\Session\SessionInterface|null
     */
    private function getSession()
    {
        $request = SymfonyCompat::getMainRequest($this->requestStack);

        return $request !== null && $request->hasSession() ? $request->getSession() : null;
    }

    private function now(): \DateTime
    {
        return new \DateTime();
    }
}
