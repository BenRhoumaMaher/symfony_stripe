<?php

namespace App\Controller;

use App\Entity\Page;
use App\Entity\Funnel;
use App\Form\PageType;
use App\Repository\PageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

#[Route('/funnel/{funnelId}/page')]
final class PageController extends AbstractController
{
    #[Route('/', name: 'app_page_index', methods: ['GET'])]
    public function index(EntityManagerInterface $manager, PageRepository $pageRepository, int $funnelId): Response
    {
        $funnel = $manager->getRepository(Funnel::class)->find($funnelId);
        if (!$funnel) {
            throw $this->createNotFoundException('Funnel not found.');
        }
        return $this->render(
            'page/index.html.twig',
            [
            'pages' => $pageRepository->findBy(['funnel' => $funnel]),
            'funnel' => $funnel,
            ]
        );
    }

    #[Route('/new', name: 'app_page_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, int $funnelId): Response
    {
        $funnel = $entityManager->getRepository(Funnel::class)->find($funnelId);
        if (!$funnel) {
            throw $this->createNotFoundException('Funnel not found.');
        }
        $page = new Page();
        $page->setFunnel($funnel);
        $form = $this->createForm(PageType::class, $page);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($page);
            $entityManager->flush();
            return $this->redirectToRoute('app_funnel_show', ['id' => $funnel->getId()], Response::HTTP_SEE_OTHER);
        }
        return $this->render(
            'page/new.html.twig',
            [
            'page' => $page,
            'form' => $form,
            'funnel' => $funnel,
            ]
        );
    }

    #[Route('/{id}', name: 'app_page_show', methods: ['GET'])]
    public function show(Page $page, int $funnelId): Response
    {
        if ($page->getFunnel()->getId() !== $funnelId) {
            throw $this->createNotFoundException('Page does not belong to this funnel.');
        }
        return $this->render(
            'page/show.html.twig',
            [
            'page' => $page,
            'funnelId' => $funnelId,
            ]
        );
    }

    #[Route('/{id}/edit', name: 'app_page_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Page $page, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(PageType::class, $page);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_page_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render(
            'page/edit.html.twig',
            [
            'page' => $page,
            'form' => $form,
            ]
        );
    }

    #[Route('/{id}', name: 'app_page_delete', methods: ['POST'])]
    public function delete(Request $request, Page $page, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$page->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($page);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_page_index', [], Response::HTTP_SEE_OTHER);
    }
}
