<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L;

use Eccube\Common\EccubeNav;

/**
 * 管理画面の「会員管理」メニューに設定画面を追加する.
 */
class Nav implements EccubeNav
{
    public static function getNav()
    {
        return [
            'customer' => [
                'children' => [
                    'customer_two_factor_ts4_l' => [
                        'name' => 'customer_two_factor_ts4_l.admin.nav',
                        'url' => 'customer_two_factor_ts4_l_admin_config',
                    ],
                ],
            ],
        ];
    }
}
