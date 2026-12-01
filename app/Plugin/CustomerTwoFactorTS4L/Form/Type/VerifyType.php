<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * 認証コードの入力.
 */
class VerifyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder->add('code', TextType::class, [
            'required' => true,
            'attr' => [
                'autocomplete' => 'one-time-code',
                'inputmode' => 'numeric',
                'maxlength' => 20,
            ],
            'constraints' => [
                new Assert\NotBlank(['message' => 'customer_two_factor_ts4_l.verify.code_blank']),
                new Assert\Length(['max' => 20]),
            ],
        ]);

        if ($options['allow_trust']) {
            // 文言はテンプレートで表示する(日数を差し込むため)
            $builder->add('trust', CheckboxType::class, [
                'label' => false,
                'required' => false,
                'mapped' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'allow_trust' => false,
            'csrf_token_id' => 'customer_two_factor_ts4_l_verify',
        ]);
    }

    public function getBlockPrefix()
    {
        return 'customer_two_factor_ts4_l_verify';
    }
}
