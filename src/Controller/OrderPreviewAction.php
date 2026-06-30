<?php

declare(strict_types=1);

namespace Sylius\AdminOrderCreationPlugin\Controller;

use Sylius\AdminOrderCreationPlugin\Factory\OrderFactoryInterface;
use Sylius\AdminOrderCreationPlugin\Form\Type\NewOrderType;
use Sylius\Component\Order\Factory\OrderItemUnitFactoryInterface;
use Sylius\Component\Order\Model\OrderInterface;
use Sylius\Component\Order\Processor\OrderProcessorInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final class OrderPreviewAction
{
    /** @var OrderFactoryInterface */
    private $orderFactory;

    /** @var FormFactoryInterface */
    private $formFactory;

    /** @var OrderProcessorInterface */
    private $orderProcessor;

    /** @var OrderItemUnitFactoryInterface */
    private $orderItemUnitFactory;

    /** @var Environment */
    private $twig;

    public function __construct(
        OrderFactoryInterface $orderFactory,
        FormFactoryInterface $formFactory,
        OrderProcessorInterface $orderProcessor,
        OrderItemUnitFactoryInterface $orderItemUnitFactory,
        Environment $twig,
    ) {
        $this->orderFactory = $orderFactory;
        $this->formFactory = $formFactory;
        $this->orderProcessor = $orderProcessor;
        $this->orderItemUnitFactory = $orderItemUnitFactory;
        $this->twig = $twig;
    }

    public function __invoke(Request $request): Response
    {
        /** @var string $customerId */
        $customerId = $request->attributes->get('customerId');

        /** @var string $channelCode */
        $channelCode = $request->attributes->get('channelCode');

        $order = $this->orderFactory->createForCustomerAndChannel($customerId, $channelCode);
        $form = $this->formFactory->create(NewOrderType::class, $order);

        /** @var OrderInterface $order */
        $order = $form->handleRequest($request)->getData();

        if ($form->isSubmitted() && $form->isValid()) {
            $this->ensureOrderItemUnits($order);
            $this->orderProcessor->process($order);

            return new Response($this->twig->render('@SyliusAdminOrderCreationPlugin/Order/preview.html.twig', [
                'form' => $form->createView(),
            ]));
        }

        $this->orderProcessor->process($order);

        return new Response($this->twig->render('@SyliusAdminOrderCreationPlugin/Order/create.html.twig', [
            'form' => $form->createView(),
        ]));
    }

    private function ensureOrderItemUnits(OrderInterface $order): void
    {
        foreach ($order->getItems() as $item) {
            if ($item->getUnits()->count() === $item->getQuantity()) {
                continue;
            }

            $targetQuantity = $item->getQuantity();
            $item->setQuantity(0);
            for ($i = 0; $i < $targetQuantity; ++$i) {
                $this->orderItemUnitFactory->createForItem($item);
            }
        }
    }
}
