<?php

namespace App\Controller;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Omnipay\Omnipay;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Psr\Log\LoggerInterface;

#[Route('/payment')]
class PaymentController extends AbstractController
{
    private EntityManagerInterface $entityManager;
    private MailerInterface $mailer;
    private LoggerInterface $logger;
    public function __construct(EntityManagerInterface $entityManager,MailerInterface $mailer, LoggerInterface $logger)
    {
        $this->entityManager = $entityManager;
        $this->mailer = $mailer;
        $this->logger = $logger;
    }
    #[Route('/process/{funnelId}/{pageId}', name: 'app_payment_process', methods: ['GET', 'POST'])]
    public function processPayment(SessionInterface $session, Request $request, int $funnelId, int $pageId): Response
    {
        $customerData = $session->get('customer_data');
        $productId = $session->get('product_to_order');
        if (!$customerData || !$productId) {
            $this->addFlash('error', 'Missing customer or product data for payment.');
            return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
        }
        $product = $this->entityManager->getRepository(Product::class)->find($productId);
        if (!$product) {
            $this->addFlash('error', 'Product not found.');
            return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
        }
        $amount = $product->getPrice();
        $currency = 'USD';
        return $this->render('payment/choose_method.html.twig', [
            'funnelId' => $funnelId,
            'pageId' => $pageId,
            'amount' => $amount,
            'productName' => $product->getName(),
        ]);
    }
    #[Route('/pay/paypal/{funnelId}/{pageId}', name: 'app_pay_paypal', methods: ['POST'])]
    public function payWithPayPal(SessionInterface $session,Request $request, int $funnelId, int $pageId): Response
    {
        $customerData = $session->get('customer_data');
        $productId = $session->get('product_to_order');
        $product = $this->entityManager->getRepository(Product::class)->find($productId);
        if (!$customerData || !$product) {
            $this->addFlash('error', 'Payment data is incomplete.');
            return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
        }
        $gateway = Omnipay::create('PayPal_Rest');
        $gateway->setClientId($this->getParameter('paypal_client_id'));
        $gateway->setSecret($this->getParameter('paypal_secret'));
        $gateway->setTestMode(true);
        try {
            $response = $gateway->purchase([
                'amount' => $product->getPrice(),
                'currency' => 'USD',
                'description' => 'Purchase of ' . $product->getName(),
                'returnUrl' => $this->generateUrl('app_paypal_complete', ['funnelId' => $funnelId, 'pageId' => $pageId], Response::HTTP_URL_SCHEME_RELATIVE),
                'cancelUrl' => $this->generateUrl('app_paypal_cancel', ['funnelId' => $funnelId, 'pageId' => $pageId], Response::HTTP_URL_SCHEME_RELATIVE),
            ])->send();
            if ($response->isRedirect()) {
                $response->redirect();
            } else {
                $this->addFlash('error', 'PayPal payment failed: ' . $response->getMessage());
                $this->logger->error('PayPal Payment Error: ' . $response->getMessage(), ['response' => $response->getData()]);
                return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
            }
        } catch (\Exception $e) {
            $this->addFlash('error', 'An error occurred during PayPal payment: ' . $e->getMessage());
            $this->logger->error('PayPal Exception: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
        }
        return new Response();
    }
    #[Route('/paypal/complete/{funnelId}/{pageId}', name: 'app_paypal_complete')]
    public function paypalComplete(Request $request, int $funnelId, int $pageId): Response
    {
        $gateway = Omnipay::create('PayPal_Rest');
        $gateway->setClientId($this->getParameter('paypal_client_id'));
        $gateway->setSecret($this->getParameter('paypal_secret'));
        $gateway->setTestMode(true);
        try {
            $response = $gateway->completePurchase([
                'transactionReference' => $request->query->get('paymentId'),
                'payerId' => $request->query->get('PayerID'),
            ])->send();
            if ($response->isSuccessful()) {
                $paymentData = $response->getData(); // Get the PayPal payment data
                $this->saveOrder('paypal', $paymentData['id'], $paymentData['state'], $funnelId);
                $this->addFlash('success', 'Payment successful with PayPal!');
                return $this->redirectToRoute('app_funnel_view_next_page', ['funnelId' => $funnelId]);
            } else {
                $this->addFlash('error', 'PayPal payment failed: ' . $response->getMessage());
                $this->logger->error('PayPal Complete Error: ' . $response->getMessage(), ['response' => $response->getData()]);
            }
        } catch (\Exception $e) {
            $this->addFlash('error', 'An error occurred completing PayPal payment: ' . $e->getMessage());
            $this->logger->error('PayPal Complete Exception: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
        }
        return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
    }
    #[Route('/paypal/cancel/{funnelId}/{pageId}', name: 'app_paypal_cancel')]
    public function paypalCancel(int $funnelId, int $pageId): Response
    {
        $this->addFlash('info', 'PayPal payment was cancelled.');
        return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
    }
    #[Route('/pay/stripe/{funnelId}/{pageId}', name: 'app_pay_stripe', methods: ['POST'])]
    public function payWithStripe(SessionInterface $session,Request $request, int $funnelId, int $pageId): Response
    {
        $customerData = $session->get('customer_data');
        $productId = $session->get('product_to_order');
        $product = $this->entityManager->getRepository(Product::class)->find($productId);
        if (!$customerData || !$product) {
            $this->addFlash('error', 'Payment data is incomplete.');
            return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
        }
        $stripeSecretKey = $this->getParameter('stripe_secret_key');
        \Stripe\Stripe::setApiKey($stripeSecretKey);
        try {
            $checkout_session = \Stripe\Checkout\Session::create([
                'line_items' => [[
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => [
                            'name' => $product->getName(),
                        ],
                        'unit_amount' => (int)($product->getPrice() * 100), // Stripe expects amount in cents
                    ],
                    'quantity' => 1,
                ]],
                'mode' => 'payment',
                'success_url' => $this->generateUrl('app_stripe_success', ['session_id' => '{CHECKOUT_SESSION_ID}', 'funnelId' => $funnelId], Response::HTTP_URL_SCHEME_RELATIVE),
                'cancel_url' => $this->generateUrl('app_stripe_cancel', ['funnelId' => $funnelId, 'pageId' => $pageId], Response::HTTP_URL_SCHEME_RELATIVE),
                'customer_email' => $customerData['email'],
            ]);
            return $this->redirect($checkout_session->url, Response::HTTP_SEE_OTHER);
        } catch (\Exception $e) {
            $this->addFlash('error', 'An error occurred during Stripe payment: ' . $e->getMessage());
            $this->logger->error('Stripe Exception: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
        }
    }
    #[Route('/stripe/success/{funnelId}', name: 'app_stripe_success')]
    public function stripeSuccess(Request $request, int $funnelId): Response
    {
        $sessionId = $request->query->get('session_id');
        $stripeSecretKey = $this->getParameter('stripe_secret_key');
        \Stripe\Stripe::setApiKey($stripeSecretKey);
        try {
            $checkoutSession = \Stripe\Checkout\Session::retrieve($sessionId);
            if ($checkoutSession->payment_status === 'paid') {
                $this->saveOrder('stripe', $checkoutSession->id, 'completed', $funnelId);
                $this->addFlash('success', 'Payment successful with Stripe!');
                return $this->redirectToRoute('app_funnel_view_next_page', ['funnelId' => $funnelId]);
            } else {
                $this->addFlash('error', 'Stripe payment not completed.');
                $this->logger->warning('Stripe Payment Not Completed: ' . $checkoutSession->payment_status, ['session_id' => $sessionId]);
            }
        } catch (\Exception $e) {
            $this->addFlash('error', 'An error occurred verifying Stripe payment: ' . $e->getMessage());
            $this->logger->error('Stripe Success Exception: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
        }
        return $this->redirectToRoute('app_funnel_view_end', ['funnelId' => $funnelId]);
    }
    #[Route('/stripe/cancel/{funnelId}/{pageId}', name: 'app_stripe_cancel')]
    public function stripeCancel(int $funnelId, int $pageId): Response
    {
        $this->addFlash('info', 'Stripe payment was cancelled.');
        return $this->redirectToRoute('app_funnel_view_page', ['funnelId' => $funnelId, 'pageId' => $pageId]);
    }
    #[Route('/process/upsell/{funnelId}/{pageId}', name: 'app_payment_process_upsell', methods: ['GET', 'POST'])]
    public function processUpsellPayment(SessionInterface $session,Request $request, int $funnelId, int $pageId): Response
    {
        $page = $this->entityManager->getRepository(Page::class)->find($pageId);
        if (!$page || $page->getType() !== 'upsell') {
            throw $this->createNotFoundException('Upsell page not found.');
        }
        $product = $page->getProduct();
        if (!$product) {
            throw $this->createNotFoundException('Upsell product not found.');
        }
        // Retrieve existing order if any (from the initial purchase)
        $initialOrderId = $session->get('last_order_id');
        $initialOrder = null;
        if ($initialOrderId) {
            $initialOrder = $this->entityManager->getRepository(Order::class)->find($initialOrderId);
        }
        if (!$initialOrder) {
            $this->addFlash('error', 'Initial order not found for upsell.');
            return $this->redirectToRoute('app_funnel_view_end', ['funnelId' => $funnelId]);
        }
        // Add upsell product to the existing order
        $orderItem = new OrderItem();
        $orderItem->setProduct($product);
        $orderItem->setPurchaseOrder($initialOrder);
        $orderItem->setQuantity(1);
        $orderItem->setPrice($product->getPrice());
        $initialOrder->addOrderItem($orderItem);
        $initialOrder->setTotalAmount($initialOrder->getTotalAmount() + $product->getPrice()); // Update total
        $this->entityManager->persist($initialOrder);
        $this->entityManager->flush();
        // Simulate immediate upsell payment success or redirect to a specific upsell payment flow
        // For simplicity, we assume the upsell is added to the order and payment is handled elsewhere or implicitly
        $this->addFlash('success', 'Upsell added to your order!');
        return $this->redirectToRoute('app_funnel_view_next_page', ['funnelId' => $funnelId]);
    }

    private function saveOrder(SessionInterface $session, string $paymentMethod, string $transactionId, string $status, int $funnelId): void
    {
        $customerData = $session->get('customer_data');
        $productId = $session->get('product_to_order');
        $product = $this->entityManager->getRepository(Product::class)->find($productId);
        if (!$customerData || !$product) {
            $this->logger->error('Attempted to save order with missing session data.');
            return;
        }
        $order = new Order();
        $order->setFirstName($customerData['firstName']);
        $order->setLastName($customerData['lastName']);
        $order->setEmail($customerData['email']);
        $order->setTotalAmount($product->getPrice());
        $order->setStatus($status === 'completed' || $status === 'approved' || $status === 'paid' ? 'completed' : 'pending'); // Adjust status mapping
        $order->setPaymentMethod($paymentMethod);
        $orderItem = new OrderItem();
        $orderItem->setProduct($product);
        $orderItem->setQuantity(1);
        $orderItem->setPrice($product->getPrice());
        $order->addOrderItem($orderItem);
        $this->entityManager->persist($order);
        $this->entityManager->flush();
        $this->session->set('last_order_id', $order->getId());
        if ($order->getStatus() === 'completed') {
            $this->sendProductAccessEmail($order);
        }
        // Clear session data specific to this purchase flow
        $this->session->remove('customer_data');
        $this->session->remove('product_to_order');
    }
    private function sendProductAccessEmail(Order $order): void
    {
        foreach ($order->getOrderItems() as $item) {
            $product = $item->getProduct();
            if ($product && $product->getDigitalProductUrl()) {
                $email = (new Email())
                    ->from('no-reply@yourdomain.com')
                    ->to($order->getEmail())
                    ->subject('Your Digital Product Access Link')
                    ->html(sprintf(
                        '<p>Dear %s,</p>' .
                        '<p>Thank you for your purchase of %s! You can access your product here:</p>' .
                        '<p><a href="%s">%s</a></p>' .
                        '<p>Best regards,</p>' .
                        '<p>Your Digital Products Team</p>',
                        $order->getFirstName(),
                        $product->getName(),
                        $product->getDigitalProductUrl(),
                        $product->getDigitalProductUrl()
                    ));
                try {
                    $this->mailer->send($email);
                    $this->logger->info(sprintf('Product access email sent to %s for product %s.', $order->getEmail(), $product->getName()));
                } catch (\Exception $e) {
                    $this->logger->error(sprintf('Failed to send product access email to %s: %s', $order->getEmail(), $e->getMessage()));
                }
            }
        }
    }
}
