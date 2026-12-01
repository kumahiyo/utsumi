<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Form\Type\Admin;

use Plugin\CustomerTwoFactorTS4L\Entity\Config;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ConfigType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $builder
            ->add('mode', ChoiceType::class, [
                'label' => 'customer_two_factor_ts4_l.admin.mode',
                'choices' => [
                    'customer_two_factor_ts4_l.admin.mode_optional' => Config::MODE_OPTIONAL,
                    'customer_two_factor_ts4_l.admin.mode_required' => Config::MODE_REQUIRED,
                ],
                'expanded' => true,
                'multiple' => false,
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('code_lifetime', IntegerType::class, [
                'label' => 'customer_two_factor_ts4_l.admin.code_lifetime',
                'property_path' => 'codeLifetime',
                'constraints' => [new Assert\NotBlank(), new Assert\Range(['min' => 1, 'max' => 60])],
            ])
            ->add('max_attempts', IntegerType::class, [
                'label' => 'customer_two_factor_ts4_l.admin.max_attempts',
                'property_path' => 'maxAttempts',
                'constraints' => [new Assert\NotBlank(), new Assert\Range(['min' => 1, 'max' => 20])],
            ])
            ->add('lock_minutes', IntegerType::class, [
                'label' => 'customer_two_factor_ts4_l.admin.lock_minutes',
                'property_path' => 'lockMinutes',
                'constraints' => [new Assert\NotBlank(), new Assert\Range(['min' => 1, 'max' => 1440])],
            ])
            ->add('resend_interval', IntegerType::class, [
                'label' => 'customer_two_factor_ts4_l.admin.resend_interval',
                'property_path' => 'resendInterval',
                'constraints' => [new Assert\NotBlank(), new Assert\Range(['min' => 0, 'max' => 3600])],
            ])
            ->add('trusted_days', IntegerType::class, [
                'label' => 'customer_two_factor_ts4_l.admin.trusted_days',
                'property_path' => 'trustedDays',
                'constraints' => [new Assert\NotBlank(), new Assert\Range(['min' => 0, 'max' => 365])],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults([
            'data_class' => Config::class,
        ]);
    }

    public function getBlockPrefix()
    {
        return 'config';
    }
}
