<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Entity;

use Doctrine\ORM\Mapping as ORM;
use Eccube\Entity\AbstractEntity;

/**
 * プラグインの設定(1行だけ).
 *
 * @ORM\Table(name="plg_customer_two_factor_ts4_l_config")
 *
 * @ORM\Entity(repositoryClass="Plugin\CustomerTwoFactorTS4L\Repository\ConfigRepository")
 */
class Config extends AbstractEntity
{
    /** 全会員に必須 */
    public const MODE_REQUIRED = 1;

    /** 会員がマイページで任意に有効化 */
    public const MODE_OPTIONAL = 2;

    public const DEFAULT_MODE = self::MODE_OPTIONAL;
    public const DEFAULT_CODE_LIFETIME = 10;
    public const DEFAULT_MAX_ATTEMPTS = 5;
    public const DEFAULT_LOCK_MINUTES = 30;
    public const DEFAULT_RESEND_INTERVAL = 60;
    public const DEFAULT_TRUSTED_DAYS = 30;

    /**
     * @var int
     *
     * @ORM\Column(name="id", type="integer", options={"unsigned":true})
     *
     * @ORM\Id
     *
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    private $id;

    /**
     * @var int
     *
     * @ORM\Column(name="mode", type="smallint", options={"unsigned":true, "default":2})
     */
    private $mode = self::DEFAULT_MODE;

    /**
     * 認証コードの有効期限(分).
     *
     * @var int
     *
     * @ORM\Column(name="code_lifetime", type="integer", options={"unsigned":true, "default":10})
     */
    private $codeLifetime = self::DEFAULT_CODE_LIFETIME;

    /**
     * ロックするまでの連続失敗回数.
     *
     * @var int
     *
     * @ORM\Column(name="max_attempts", type="integer", options={"unsigned":true, "default":5})
     */
    private $maxAttempts = self::DEFAULT_MAX_ATTEMPTS;

    /**
     * ロックする時間(分).
     *
     * @var int
     *
     * @ORM\Column(name="lock_minutes", type="integer", options={"unsigned":true, "default":30})
     */
    private $lockMinutes = self::DEFAULT_LOCK_MINUTES;

    /**
     * 再送信できるまでの間隔(秒).
     *
     * @var int
     *
     * @ORM\Column(name="resend_interval", type="integer", options={"unsigned":true, "default":60})
     */
    private $resendInterval = self::DEFAULT_RESEND_INTERVAL;

    /**
     * 端末を記憶する日数(0 で機能を使わない).
     *
     * @var int
     *
     * @ORM\Column(name="trusted_days", type="integer", options={"unsigned":true, "default":30})
     */
    private $trustedDays = self::DEFAULT_TRUSTED_DAYS;

    public function getId()
    {
        return $this->id;
    }

    public function getMode(): int
    {
        return (int) $this->mode;
    }

    public function setMode($mode): self
    {
        $this->mode = (int) $mode;

        return $this;
    }

    public function isRequiredMode(): bool
    {
        return $this->getMode() === self::MODE_REQUIRED;
    }

    public function getCodeLifetime(): int
    {
        return (int) $this->codeLifetime;
    }

    public function setCodeLifetime($codeLifetime): self
    {
        $this->codeLifetime = (int) $codeLifetime;

        return $this;
    }

    public function getMaxAttempts(): int
    {
        return (int) $this->maxAttempts;
    }

    public function setMaxAttempts($maxAttempts): self
    {
        $this->maxAttempts = (int) $maxAttempts;

        return $this;
    }

    public function getLockMinutes(): int
    {
        return (int) $this->lockMinutes;
    }

    public function setLockMinutes($lockMinutes): self
    {
        $this->lockMinutes = (int) $lockMinutes;

        return $this;
    }

    public function getResendInterval(): int
    {
        return (int) $this->resendInterval;
    }

    public function setResendInterval($resendInterval): self
    {
        $this->resendInterval = (int) $resendInterval;

        return $this;
    }

    public function getTrustedDays(): int
    {
        return (int) $this->trustedDays;
    }

    public function setTrustedDays($trustedDays): self
    {
        $this->trustedDays = (int) $trustedDays;

        return $this;
    }
}
