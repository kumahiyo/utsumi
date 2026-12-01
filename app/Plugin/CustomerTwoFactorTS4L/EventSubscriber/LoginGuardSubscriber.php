<?php

/*
 * This file is part of CustomerTwoFactorTS4L
 *
 * Copyright(c) トリプレックス・システムズ All Rights Reserved.
 *
 * For the license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\CustomerTwoFactorTS4L\EventSubscriber;

use Eccube\Common\EccubeConfig;
use Eccube\Entity\Customer;
use Plugin\CustomerTwoFactorTS4L\Service\Compat\SymfonyCompat;
use Plugin\CustomerTwoFactorTS4L\Service\TwoFactorService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\KernelEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * パスワードでログインしたが二段階認証が済んでいない会員を、認証コードの入力画面へ移動させる.
 * 認証が済むまで、ショップのほかのページは表示しない.
 */
class LoginGuardSubscriber implements EventSubscriberInterface
{
    /** 二段階認証が済んでいなくても表示するページ */
    public const ALLOWED_ROUTES = [
        'customer_two_factor_ts4_l_verify',
        'customer_two_factor_ts4_l_resend',
        'logout',
    ];

    /** @var TokenStorageInterface */
    private $tokenStorage;

    /** @var UrlGeneratorInterface */
    private $urlGenerator;

    /** @var TwoFactorService */
    private $twoFactorService;

    /** @var EccubeConfig */
    private $eccubeConfig;

    public function __construct(
        TokenStorageInterface $tokenStorage,
        UrlGeneratorInterface $urlGenerator,
        TwoFactorService $twoFactorService,
        EccubeConfig $eccubeConfig
    ) {
        $this->tokenStorage = $tokenStorage;
        $this->urlGenerator = $urlGenerator;
        $this->twoFactorService = $twoFactorService;
        $this->eccubeConfig = $eccubeConfig;
    }

    public static function getSubscribedEvents(): array
    {
        // 本体の管理画面の二段階認証と同じタイミング(コントローラの直前)
        return [
            KernelEvents::CONTROLLER_ARGUMENTS => ['onControllerArguments', 7],
        ];
    }

    /**
     * @param KernelEvent $event ControllerArgumentsEvent(Symfony 4.3 以降)または FilterControllerArgumentsEvent
     */
    public function onControllerArguments(KernelEvent $event): void
    {
        if (!SymfonyCompat::isMainRequest($event)) {
            return;
        }

        $request = $event->getRequest();
        if ($this->isAdminPath($request->getPathInfo())) {
            return;
        }

        $route = (string) $request->attributes->get('_route');
        if (in_array($route, self::ALLOWED_ROUTES, true) || strpos($route, '_') === 0) {
            // _wdt, _profiler などの開発用のページ
            return;
        }

        $token = $this->tokenStorage->getToken();
        $Customer = $token !== null ? $token->getUser() : null;
        if (!$Customer instanceof Customer) {
            return;
        }

        if (!$this->twoFactorService->isRequiredFor($Customer)) {
            return;
        }
        if ($this->twoFactorService->isVerified($Customer, $request)) {
            return;
        }

        $url = $this->urlGenerator->generate('customer_two_factor_ts4_l_verify');

        if ($request->isXmlHttpRequest()) {
            $message = trans('customer_two_factor_ts4_l.verify.not_completed');
            $event->setController(function () use ($url, $message) {
                return new JsonResponse(['done' => false, 'messages' => [$message], 'redirect' => $url], 401);
            });

            return;
        }

        if ($request->isMethod('GET')) {
            $this->twoFactorService->saveTargetPath($request->getRequestUri());
        }

        $event->setController(function () use ($url) {
            return new RedirectResponse($url);
        });
    }

    private function isAdminPath(string $pathInfo): bool
    {
        $adminPath = '/'.trim((string) $this->eccubeConfig->get('eccube_admin_route'), '/').'/';

        return strpos(rawurldecode($pathInfo), $adminPath) === 0;
    }
}
