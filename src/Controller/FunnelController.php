<?php

namespace App\Controller;

use App\Entity\Funnel;
use App\Form\FunnelType;
use App\Repository\FunnelRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/funnel')]
final class FunnelController extends AbstractController
{
    #[Route(name: 'app_funnel_index', methods: ['GET'])]
    public function index(FunnelRepository $funnelRepository): Response
    {
        return $this->render('funnel/index.html.twig', [
            'funnels' => $funnelRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_funnel_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $funnel = new Funnel();
        $form = $this->createForm(FunnelType::class, $funnel);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($funnel);
            $entityManager->flush();

            return $this->redirectToRoute('app_funnel_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('funnel/new.html.twig', [
            'funnel' => $funnel,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_funnel_show', methods: ['GET'])]
    public function show(Funnel $funnel): Response
    {
        return $this->render('funnel/show.html.twig', [
            'funnel' => $funnel,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_funnel_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, Funnel $funnel, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(FunnelType::class, $funnel);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_funnel_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('funnel/edit.html.twig', [
            'funnel' => $funnel,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_funnel_delete', methods: ['POST'])]
    public function delete(Request $request, Funnel $funnel, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$funnel->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($funnel);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_funnel_index', [], Response::HTTP_SEE_OTHER);
    }
}
