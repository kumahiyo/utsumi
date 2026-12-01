<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Twig\Extension;

use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Extension\EscaperExtension;

/**
 * メールのテンプレートで使う「safe_textmail」(本体と同じ、< > を全角にする)を、本体にない場合に登録する.
 *
 * 本体では EC-CUBE 4.1 以降に Eccube\Twig\Extension\SafeTextmailEscaperExtension がある. 4.0 にはないため、
 * {% autoescape 'safe_textmail' %} のメールが「Invalid escaping strategy」で送れなくなる.
 */
class TextmailEscaperExtension extends AbstractExtension
{
    public const STRATEGY = 'safe_textmail';

    public function __construct(Environment $twig)
    {
        // 本体にある場合(4.1 以降)は、本体の拡張が登録する
        if (class_exists('Eccube\\Twig\\Extension\\SafeTextmailEscaperExtension')) {
            return;
        }
        $escaper = $twig->getExtension(EscaperExtension::class);
        if (array_key_exists(self::STRATEGY, $escaper->getEscapers())) {
            return;
        }
        $escaper->setEscaper(self::STRATEGY, function ($twig, $string, $charset) {
            return str_replace(['<', '>'], ['＜', '＞'], (string) $string);
        });
    }
}
