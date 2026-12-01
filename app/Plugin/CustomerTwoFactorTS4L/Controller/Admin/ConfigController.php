<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\Controller\Admin;

use Eccube\Controller\AbstractController;
use Eccube\Repository\CustomerRepository;
use Plugin\CustomerTwoFactorTS4L\Form\Type\Admin\ConfigType;
use Plugin\CustomerTwoFactorTS4L\Repository\ConfigRepository;
use Plugin\CustomerTwoFactorTS4L\Service\TwoFactorMailService;
use Plugin\CustomerTwoFactorTS4L\Service\TwoFactorService;
use Sensio\Bundle\FrameworkExtraBundle\Configuration\Template;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;

class ConfigController extends AbstractController
{
    /** @var ConfigRepository */
    private $configRepository;

    /** @var CustomerRepository */
    private $customerRepository;

    /** @var TwoFactorService */
    private $twoFactorService;

    /** @var TwoFactorMailService */
    private $twoFactorMailService;

    public function __construct(
        ConfigRepository $configRepository,
        CustomerRepository $customerRepository,
        TwoFactorService $twoFactorService,
        TwoFactorMailService $twoFactorMailService
    ) {
        $this->configRepository = $configRepository;
        $this->customerRepository = $customerRepository;
        $this->twoFactorService = $twoFactorService;
        $this->twoFactorMailService = $twoFactorMailService;
    }

    /**
     * 設定画面(会員管理 > 会員ログイン二段階認証、プラグイン一覧の設定).
     *
     * @Route("/%eccube_admin_route%/customer_two_factor_ts4_l/config", name="customer_two_factor_ts4_l_admin_config", methods={"GET", "POST"})
     *
     * @Template("@CustomerTwoFactorTS4L/admin/config.twig")
     */
    public function index(Request $request)
    {
        $Config = $this->configRepository->get();
        $form = $this->createForm(ConfigType::class, $Config);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($Config);
            $this->entityManager->flush();
            $this->addSuccess('admin.common.save_complete', 'admin');

            return $this->redirectToRoute('customer_two_factor_ts4_l_admin_config');
        }

        return [
            'form' => $form->createView(),
            'MailTemplate' => $this->twoFactorMailService->findTemplate(TwoFactorMailService::TEMPLATE_CODE),
        ];
    }

    /**
     * 会員の二段階認証の状態(会員による有効化・ロック・記憶した端末)をリセットする.
     *
     * @Route("/%eccube_admin_route%/customer_two_factor_ts4_l/reset/{id}", requirements={"id" = "\d+"}, name="customer_two_factor_ts4_l_admin_reset", methods={"POST"})
     */
    public function reset(Request $request, $id)
    {
        $this->isTokenValid();

        $Customer = $this->customerRepository->find($id);
        if (!$Customer) {
            throw new NotFoundHttpException();
        }

        $this->twoFactorService->reset($Customer);
        log_info('[CustomerTwoFactorTS4L] 管理画面から二段階認証をリセットしました', ['customer_id' => $Customer->getId()]);
        $this->addSuccess('customer_two_factor_ts4_l.admin.reset_complete', 'admin');

        return $this->redirectToRoute('admin_customer_edit', ['id' => $Customer->getId()]);
    }
}
