<?php

namespace App\Controller;

use App\Entity\Page;
use App\Entity\Funnel;
use App\Form\OrderType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

#[Route('/view/funnel')]
class FunnelViewerController extends AbstractController
{
    private EntityManagerInterface $entityManager;
    public function __construct(
        EntityManagerInterface $entityManager,
    ) {
        $this->entityManager = $entityManager;
    }
    #[Route('/{funnelId}', name: 'app_funnel_view_start')]
    public function viewFunnelStart(int $funnelId): Response
    {
        $funnel = $this->entityManager->getRepository(
            Funnel::class
        )->find($funnelId);
        if (!$funnel) {
            throw $this->createNotFoundException('Funnel not found.');
        }
        $firstPage = $funnel->getPages()->first();
        if (!$firstPage) {
            return $this->render(
                'funnel_viewer/no_pages.html.twig',
                [
                'funnel' => $funnel,
                ]
            );
        }
        return $this->redirectToRoute(
            'app_funnel_view_page',
            [
            'funnelId' => $funnel->getId(),
            'pageId' => $firstPage->getId(),
            ]
        );
    }
    #[Route('/{funnelId}/page/{pageId}', name: 'app_funnel_view_page')]
    public function viewPage(SessionInterface $session, Request $request, int $funnelId, int $pageId): Response
    {
        $funnel = $this->entityManager->getRepository(
            Funnel::class
        )->find($funnelId);
        $page = $this->entityManager->getRepository(Page::class)->find($pageId);
        if (!$funnel || !$page || $page->getFunnel()->getId() !== $funnel->getId()) {
            throw $this->createNotFoundException('Page or Funnel not found, or page does not belong to this funnel.');
        }
        $session->set('current_funnel_id', $funnelId);
        $session->set('current_page_id', $pageId);
        $template = 'funnel_viewer/page_template.html.twig';

        if ($page->getType() === 'order') {
            $product = $page->getProduct();
            if (!$product) {
                throw $this->createNotFoundException(
                    'Order page requires a product.'
                );
            }
            $form = $this->createForm(OrderType::class);
            $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) {

                $customerData = $form->getData();
                $session->set('customer_data', $customerData);
                $session->set('product_to_order', $product->getId());
                return $this->redirectToRoute(
                    'app_payment_process',
                    [
                    'funnelId' => $funnelId,
                    'pageId' => $pageId,
                    ]
                );
            }
            return $this->render(
                'funnel_viewer/order_page.html.twig',
                [
                'funnel' => $funnel,
                'page' => $page,
                'product' => $product,
                'form' => $form->createView(),
                ]
            );
        } elseif ($page->getType() === 'upsell') {
            $product = $page->getProduct();
            if (!$product) {
                throw $this->createNotFoundException('Upsell page requires a product.');
            }
            return $this->render(
                'funnel_viewer/upsell_page.html.twig',
                [
                'funnel' => $funnel,
                'page' => $page,
                'product' => $product,
                ]
            );
        } elseif ($page->getType() === 'thankyou') {
            return $this->render('funnel_viewer/thankyou_page.html.twig', [
                'funnel' => $funnel,
                'page' => $page,
            ]);
        }
        return $this->render($template, [
            'funnel' => $funnel,
            'page' => $page,
        ]);
    }
    #[Route('/{funnelId}/next', name: 'app_funnel_view_next_page')]
    public function nextPage(int $funnelId): Response
    {
        $funnel = $this->entityManager->getRepository(
            Funnel::class
        )->find($funnelId);
        if (!$funnel) {
            throw $this->createNotFoundException('Funnel not found.');
        }
        $currentPageId = $this->session->get('current_page_id');
        $pages = $funnel->getPages()->toArray();
        usort($pages, fn ($a, $b) => $a->getId() <=> $b->getId()); // Sort pages by ID for consistent order
        $nextPage = null;
        foreach ($pages as $index => $page) {
            if ($page->getId() === $currentPageId) {
                if (isset($pages[$index + 1])) {
                    $nextPage = $pages[$index + 1];
                    break;
                }
            }
        }
        if ($nextPage) {
            return $this->redirectToRoute('app_funnel_view_page', [
                'funnelId' => $funnel->getId(),
                'pageId' => $nextPage->getId(),
            ]);
        }

        return $this->redirectToRoute('app_funnel_view_end', ['funnelId' => $funnelId]);
    }
    #[Route('/{funnelId}/end', name: 'app_funnel_view_end')]
    public function endFunnel(SessionInterface $session, int $funnelId): Response
    {
        $funnel = $this->entityManager->getRepository(
            Funnel::class
        )->find($funnelId);
        if (!$funnel) {
            throw $this->createNotFoundException('Funnel not found.');
        }
        $session->remove('current_funnel_id');
        $session->remove('current_page_id');
        $session->remove('customer_data');
        $session->remove('product_to_order');
        return $this->render(
            'funnel_viewer/funnel_end.html.twig',
            [
            'funnel' => $funnel,
            ]
        );
    }
}
