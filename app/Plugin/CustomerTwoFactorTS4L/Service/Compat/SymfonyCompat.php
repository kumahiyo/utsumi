<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Service\Compat;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Symfony のバージョンによるメソッド名の違いを吸収する.
 */
class SymfonyCompat
{
    /**
     * Symfony 5.3 以降は isMainRequest、それより前は isMasterRequest.
     *
     * @param object $event Symfony\Component\HttpKernel\Event\KernelEvent
     */
    public static function isMainRequest($event): bool
    {
        return method_exists($event, 'isMainRequest') ? $event->isMainRequest() : $event->isMasterRequest();
    }

    /**
     * Symfony 5.3 以降は getMainRequest、それより前は getMasterRequest.
     *
     * @return \Symfony\Component\HttpFoundation\Request|null
     */
    public static function getMainRequest(RequestStack $requestStack)
    {
        return method_exists($requestStack, 'getMainRequest')
            ? $requestStack->getMainRequest()
            : $requestStack->getMasterRequest();
    }

    /**
     * Cookie を作る. with*() は Symfony 5.1 以降のため、すべてのバージョンにあるコンストラクタを使う.
     */
    public static function cookie(string $name, string $value, \DateTime $expire, string $path, bool $secure): Cookie
    {
        return new Cookie($name, $value, $expire, $path, null, $secure, true, false, Cookie::SAMESITE_LAX);
    }
}
