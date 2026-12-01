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
use Eccube\Entity\Customer;
use Eccube\Repository\AbstractRepository;
use Plugin\CustomerTwoFactorTS4L\Entity\CustomerStatus;

class CustomerStatusRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CustomerStatus::class);
    }

    /**
     * @return CustomerStatus|null
     */
    public function findByCustomer(Customer $Customer)
    {
        return $this->findOneBy(['Customer' => $Customer]);
    }
}
