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
 * 認証コードの入力を省略する端末(「この端末を記憶する」).
 * Cookie に入れたランダムな値の SHA-256 だけを保存する.
 *
 * @ORM\Table(name="plg_customer_two_factor_ts4_l_device", indexes={@ORM\Index(name="plg_ctf_ts4_l_device_token_idx", columns={"token_hash"})})
 *
 * @ORM\Entity(repositoryClass="Plugin\CustomerTwoFactorTS4L\Repository\TrustedDeviceRepository")
 */
class TrustedDevice extends AbstractEntity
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
     * @ORM\ManyToOne(targetEntity="Eccube\Entity\Customer")
     *
     * @ORM\JoinColumn(name="customer_id", referencedColumnName="id", nullable=false, onDelete="CASCADE")
     */
    private $Customer;

    /**
     * @var string
     *
     * @ORM\Column(name="token_hash", type="string", length=64)
     */
    private $tokenHash;

    /**
     * @var string|null
     *
     * @ORM\Column(name="user_agent", type="string", length=255, nullable=true)
     */
    private $userAgent;

    /**
     * @var \DateTime
     *
     * @ORM\Column(name="expire_date", type="datetimetz")
     */
    private $expireDate;

    /**
     * @var \DateTime
     *
     * @ORM\Column(name="create_date", type="datetimetz")
     */
    private $createDate;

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

    public function getTokenHash(): ?string
    {
        return $this->tokenHash;
    }

    public function setTokenHash(string $tokenHash): self
    {
        $this->tokenHash = $tokenHash;

        return $this;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): self
    {
        $this->userAgent = $userAgent !== null ? mb_substr($userAgent, 0, 255) : null;

        return $this;
    }

    public function getExpireDate(): ?\DateTime
    {
        return $this->expireDate;
    }

    public function setExpireDate(\DateTime $expireDate): self
    {
        $this->expireDate = $expireDate;

        return $this;
    }

    public function getCreateDate(): ?\DateTime
    {
        return $this->createDate;
    }

    public function setCreateDate(\DateTime $createDate): self
    {
        $this->createDate = $createDate;

        return $this;
    }
}
