<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Repository;

use Symfony\Bridge\Doctrine\RegistryInterface as ManagerRegistry;
use Eccube\Repository\AbstractRepository;
use Plugin\CustomerTwoFactorTS4L\Entity\Config;

class ConfigRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Config::class);
    }

    /**
     * 設定を取得する. 未登録の場合は初期値のインスタンスを返す(永続化はしない).
     */
    public function get(): Config
    {
        $Config = $this->findOneBy([], ['id' => 'ASC']);

        return $Config ?? new Config();
    }
}
