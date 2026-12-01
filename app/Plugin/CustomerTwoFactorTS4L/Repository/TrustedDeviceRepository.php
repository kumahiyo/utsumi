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
use Plugin\CustomerTwoFactorTS4L\Entity\TrustedDevice;

class TrustedDeviceRepository extends AbstractRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TrustedDevice::class);
    }

    /**
     * @return TrustedDevice|null
     */
    public function findValid(Customer $Customer, string $tokenHash, \DateTime $now)
    {
        return $this->createQueryBuilder('d')
            ->where('d.Customer = :Customer')
            ->andWhere('d.tokenHash = :tokenHash')
            ->andWhere('d.expireDate > :now')
            ->setParameter('Customer', $Customer)
            ->setParameter('tokenHash', $tokenHash)
            ->setParameter('now', $now)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countValid(Customer $Customer, \DateTime $now): int
    {
        return (int) $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->where('d.Customer = :Customer')
            ->andWhere('d.expireDate > :now')
            ->setParameter('Customer', $Customer)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function deleteByCustomer(Customer $Customer): int
    {
        return $this->createQueryBuilder('d')
            ->delete()
            ->where('d.Customer = :Customer')
            ->setParameter('Customer', $Customer)
            ->getQuery()
            ->execute();
    }

    public function deleteExpired(\DateTime $now): int
    {
        return $this->createQueryBuilder('d')
            ->delete()
            ->where('d.expireDate <= :now')
            ->setParameter('now', $now)
            ->getQuery()
            ->execute();
    }
}
