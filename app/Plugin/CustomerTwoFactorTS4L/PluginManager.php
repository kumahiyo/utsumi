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

use Doctrine\ORM\EntityManagerInterface;
use Eccube\Common\EccubeConfig;
use Eccube\Entity\Layout;
use Eccube\Entity\MailTemplate;
use Eccube\Entity\Page;
use Eccube\Entity\PageLayout;
use Eccube\Plugin\AbstractPluginManager;
use Plugin\CustomerTwoFactorTS4L\Entity\Config;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

class PluginManager extends AbstractPluginManager
{
    /**
     * ショップの画面(ルート名 => [ページ名, テンプレート]).
     * ページとして登録し、下層ページ用レイアウト(ヘッダー・フッター)で表示する.
     * update() でも使うため、他のクラスの定数ではなくここに直接書く.
     */
    private const PAGES = [
        'customer_two_factor_ts4_l_verify' => ['二段階認証(認証コードの入力)', 'CustomerTwoFactorTS4L/Resource/template/default/verify'],
        'customer_two_factor_ts4_l_setting' => ['MYページ/二段階認証の設定', 'CustomerTwoFactorTS4L/Resource/template/default/setting'],
    ];

    /** 下層ページ用レイアウト */
    private const LAYOUT_ID = 2;

    /**
     * 有効化のときに登録するメールテンプレート(ファイル名 => [名前, 件名]).
     *
     * Service\TwoFactorMailService::TEMPLATES と同じ内容. アップデートのときは、同じリクエストの中に
     * 旧バージョンのクラスが読み込まれていて定数が古い値になることがあるため、ここに直接書いている.
     */
    public const MAIL_TEMPLATES = [
        'CustomerTwoFactorTS4L/Resource/template/Mail/two_factor_code.twig' => ['会員ログイン 認証コード通知メール', 'ログイン認証コードのお知らせ'],
    ];

    public function enable(array $meta, ContainerInterface $container)
    {
        $em = $container->get('doctrine')->getManager();
        $this->createConfig($em);
        $this->createMailTemplates($em);
        $this->createPages($em);
    }

    public function update(array $meta, ContainerInterface $container)
    {
        $em = $container->get('doctrine')->getManager();
        $this->createConfig($em);
        $this->createMailTemplates($em);
        $this->createPages($em);
    }

    public function uninstall(array $meta, ContainerInterface $container)
    {
        $em = $container->get('doctrine')->getManager();
        $this->removeMailTemplates($em, $container);
        $this->removePages($em);
    }

    /**
     * ショップの画面をページとして登録する(登録済みのものはそのまま).
     * 登録しないと、レイアウトが当たらず、ヘッダー・フッターのない画面になる.
     */
    private function createPages(EntityManagerInterface $em): void
    {
        $Layout = $em->find(Layout::class, self::LAYOUT_ID);
        $sortNo = (int) $em->createQueryBuilder()
            ->select('COALESCE(MAX(pl.sort_no), 0)')
            ->from(PageLayout::class, 'pl')
            ->getQuery()
            ->getSingleScalarResult();

        foreach (self::PAGES as $url => [$name, $fileName]) {
            if ($em->getRepository(Page::class)->findOneBy(['url' => $url])) {
                continue;
            }
            $Page = (new Page())
                ->setName($name)
                ->setUrl($url)
                ->setFileName($fileName)
                ->setEditType(Page::EDIT_TYPE_DEFAULT)
                // 会員だけが使う画面のため、検索エンジンに登録させない
                ->setMetaRobots('noindex')
                ->setCreateDate(new \DateTime())
                ->setUpdateDate(new \DateTime());
            $em->persist($Page);
            $em->flush();

            if ($Layout) {
                $PageLayout = (new PageLayout())
                    ->setPage($Page)
                    ->setPageId($Page->getId())
                    ->setLayout($Layout)
                    ->setLayoutId($Layout->getId())
                    ->setSortNo(++$sortNo);
                $em->persist($PageLayout);
                $em->flush();
            }
        }
    }

    private function removePages(EntityManagerInterface $em): void
    {
        foreach (array_keys(self::PAGES) as $url) {
            $Page = $em->getRepository(Page::class)->findOneBy(['url' => $url]);
            if (!$Page) {
                continue;
            }
            foreach ($em->getRepository(PageLayout::class)->findBy(['page_id' => $Page->getId()]) as $PageLayout) {
                $em->remove($PageLayout);
            }
            $em->flush();
            $em->remove($Page);
            $em->flush();
        }
    }

    private function createConfig(EntityManagerInterface $em): void
    {
        // 有効化の時点ではプラグインのリポジトリがサービスとして登録されていない場合があるため、
        // $em->getRepository() を使わずにクエリで確認する.
        $count = (int) $em->createQueryBuilder()
            ->select('COUNT(c.id)')
            ->from(Config::class, 'c')
            ->getQuery()
            ->getSingleScalarResult();
        if ($count > 0) {
            return;
        }
        $em->persist(new Config());
        $em->flush();
    }

    private function createMailTemplates(EntityManagerInterface $em): void
    {
        $repository = $em->getRepository(MailTemplate::class);
        foreach (self::MAIL_TEMPLATES as $fileName => $info) {
            if ($repository->findOneBy(['file_name' => $fileName])) {
                continue;
            }
            $now = new \DateTime();
            $MailTemplate = (new MailTemplate())
                ->setName($info[0])
                ->setFileName($fileName)
                ->setMailSubject($info[1])
                ->setCreateDate($now)
                ->setUpdateDate($now);
            // 管理画面から削除できないようにする(この項目があるバージョンだけ)
            if (method_exists($MailTemplate, 'setDeletable')) {
                $MailTemplate->setDeletable(false);
            }
            $em->persist($MailTemplate);
        }
        $em->flush();
    }

    private function removeMailTemplates(EntityManagerInterface $em, ContainerInterface $container): void
    {
        $repository = $em->getRepository(MailTemplate::class);
        $fs = new Filesystem();
        $themeDir = $container->get(EccubeConfig::class)->get('eccube_theme_front_dir');

        foreach (array_keys(self::MAIL_TEMPLATES) as $fileName) {
            $MailTemplate = $repository->findOneBy(['file_name' => $fileName]);
            if ($MailTemplate) {
                $em->remove($MailTemplate);
            }
            // 管理画面で編集されたテンプレート(app/template/{theme}/...)も削除する
            $htmlFileName = preg_replace('/\.twig$/', '.html.twig', $fileName);
            $fs->remove([$themeDir.'/'.$fileName, $themeDir.'/'.$htmlFileName]);
        }
        $em->flush();
    }
}
