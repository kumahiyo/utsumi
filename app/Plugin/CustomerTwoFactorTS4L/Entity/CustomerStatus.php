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
use Eccube\Entity\Customer;

/**
 * 会員ごとの二段階認証の状態(有効化・発行中のコード・失敗回数・ロック).
 *
 * @ORM\Table(name="plg_customer_two_factor_ts4_l_status")
 *
 * @ORM\Entity(repositoryClass="Plugin\CustomerTwoFactorTS4L\Repository\CustomerStatusRepository")
 */
class CustomerStatus extends AbstractEntity
{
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
     * @var Customer
     *
     * @ORM\OneToOne(targetEntity="Eccube\Entity\Customer")
     *
     * @ORM\JoinColumn(name="customer_id", referencedColumnName="id", nullable=false, unique=true, onDelete="CASCADE")
     */
    private $Customer;

    /**
     * 会員自身が有効にしたか(「会員が任意に有効化」のときに使う).
     *
     * @var bool
     *
     * @ORM\Column(name="enabled", type="boolean", options={"default":false})
     */
    private $enabled = false;

    /**
     * 発行中の認証コード(HMAC-SHA256. 平文は保存しない).
     *
     * @var string|null
     *
     * @ORM\Column(name="code_hash", type="string", length=255, nullable=true)
     */
    private $codeHash;

    /**
     * @var \DateTime|null
     *
     * @ORM\Column(name="code_expire_date", type="datetimetz", nullable=true)
     */
    private $codeExpireDate;

    /**
     * @var \DateTime|null
     *
     * @ORM\Column(name="code_sent_date", type="datetimetz", nullable=true)
     */
    private $codeSentDate;

    /**
     * @var int
     *
     * @ORM\Column(name="failed_count", type="integer", options={"unsigned":true, "default":0})
     */
    private $failedCount = 0;

    /**
     * @var \DateTime|null
     *
     * @ORM\Column(name="lock_until", type="datetimetz", nullable=true)
     */
    private $lockUntil;

    public function getId()
    {
        return $this->id;
    }

    /**
     * @return Customer|null
     */
    public function getCustomer()
    {
        return $this->Customer;
    }

    public function setCustomer(Customer $Customer): self
    {
        $this->Customer = $Customer;

        return $this;
    }

    public function isEnabled(): bool
    {
        return (bool) $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getCodeHash(): ?string
    {
        return $this->codeHash;
    }

    public function setCodeHash(?string $codeHash): self
    {
        $this->codeHash = $codeHash;

        return $this;
    }

    public function getCodeExpireDate(): ?\DateTime
    {
        return $this->codeExpireDate;
    }

    public function setCodeExpireDate(?\DateTime $codeExpireDate): self
    {
        $this->codeExpireDate = $codeExpireDate;

        return $this;
    }

    public function getCodeSentDate(): ?\DateTime
    {
        return $this->codeSentDate;
    }

    public function setCodeSentDate(?\DateTime $codeSentDate): self
    {
        $this->codeSentDate = $codeSentDate;

        return $this;
    }

    public function getFailedCount(): int
    {
        return (int) $this->failedCount;
    }

    public function setFailedCount(int $failedCount): self
    {
        $this->failedCount = $failedCount;

        return $this;
    }

    public function getLockUntil(): ?\DateTime
    {
        return $this->lockUntil;
    }

    public function setLockUntil(?\DateTime $lockUntil): self
    {
        $this->lockUntil = $lockUntil;

        return $this;
    }

    /**
     * 発行中のコードを消す.
     */
    public function clearCode(): self
    {
        $this->codeHash = null;
        $this->codeExpireDate = null;
        $this->codeSentDate = null;

        return $this;
    }
}
