<?php

declare(strict_types=1);

namespace Frosh\ShareBasket\Services;

use Frosh\ShareBasket\Core\Content\ShareBasket\Aggregate\ShareBasketLineItem\ShareBasketLineItemEntity;
use Frosh\ShareBasket\Core\Content\ShareBasket\Events\ShareBasketAddLineItemEvent;
use Frosh\ShareBasket\Core\Content\ShareBasket\Events\ShareBasketCleanupCriteriaEvent;
use Frosh\ShareBasket\Core\Content\ShareBasket\Events\ShareBasketLineItemCreatedEvent;
use Frosh\ShareBasket\Core\Content\ShareBasket\Events\ShareBasketPrepareLineItemEvent;
use Frosh\ShareBasket\Core\Content\ShareBasket\ShareBasketCollection;
use Frosh\ShareBasket\Core\Content\ShareBasket\ShareBasketDefinition;
use Frosh\ShareBasket\Core\Content\ShareBasket\ShareBasketEntity;
use Frosh\ShareBasket\Exception\ShareBasketNotFoundException;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItemFactoryHandler\PromotionLineItemFactory;
use Shopware\Core\Checkout\Cart\SalesChannel\CartService;
use Shopware\Core\Checkout\Promotion\Cart\PromotionProcessor;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SalesChannel\Entity\SalesChannelRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

readonly class ShareBasketService implements ShareBasketServiceInterface
{
    private const MAX_PERSIST_ATTEMPTS = 4;

    private const DEFAULT_CLEANUP_INTERVAL_IN_MONTHS = 6;

    /**
     * @param EntityRepository<ShareBasketCollection> $froshShareBasketRepository
     * @param SalesChannelRepository<ProductCollection> $productRepository
     * @param EntityRepository<EntityCollection<Entity>> $shareBasketCustomerRepository
     */
    public function __construct(
        private CartService $cartService,
        private EntityRepository $froshShareBasketRepository,
        private RouterInterface $router,
        #[Autowire(service: 'sales_channel.product.repository')]
        private SalesChannelRepository $productRepository,
        private SystemConfigService $systemConfigService,
        private EventDispatcherInterface $eventDispatcher,
        #[Autowire(service: 'frosh_share_basket_customer.repository')]
        private EntityRepository $shareBasketCustomerRepository,
        private PromotionLineItemFactory $promotionLineItemFactory,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public function saveCart(Request $request, array $data, SalesChannelContext $salesChannelContext): ?string
    {
        $criteria = new Criteria();
        $criteria
            ->addFilter(new EqualsFilter('salesChannelId', $salesChannelContext->getSalesChannelId()))
            ->addFilter(new EqualsFilter('hash', $data['hash']))
        ;

        $shareBasketEntity = $this->froshShareBasketRepository->search($criteria, $salesChannelContext->getContext())->getEntities()->first();
        if ($shareBasketEntity instanceof ShareBasketEntity) {
            $data['id'] = $shareBasketEntity->getId();
            $data['basketId'] = $shareBasketEntity->getBasketId();
            if ($request->getSession()->get('froshShareBasketHash') !== $data['hash']) {
                $data['saveCount'] = $shareBasketEntity->increaseSaveCount();
            }

            unset($data['lineItems']);
            $this->froshShareBasketRepository->update([$data], $salesChannelContext->getContext());
            $request->getSession()->set('froshShareBasketHash', $data['hash']);

            $this->persistSavedCartToCustomer($shareBasketEntity->getId(), $salesChannelContext);

            return $this->generateBasketUrl($data['basketId']);
        }

        return $this->persistCart($request, $salesChannelContext, $data);
    }

    public function loadCart(Request $request, SalesChannelContext $salesChannelContext): ?Cart
    {
        if (!$request->attributes->has('basketId')) {
            throw new \InvalidArgumentException('Parameter basketId missing');
        }

        $basketId = $request->attributes->get('basketId');

        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('salesChannelId', $salesChannelContext->getSalesChannel()->getId()));
        $criteria->addFilter(new EqualsFilter('basketId', $basketId));
        $criteria->addAssociation('lineItems');

        /** @var ShareBasketEntity|null $shareBasketEntity */
        $shareBasketEntity = $this->froshShareBasketRepository->search($criteria, $salesChannelContext->getContext())->getEntities()->first();

        if (!$shareBasketEntity instanceof ShareBasketEntity) {
            throw new ShareBasketNotFoundException((string) $basketId);
        }

        $request->getSession()->set('froshShareBasketHash', $shareBasketEntity->getHash());

        $token = $request->request->getAlnum('token', $salesChannelContext->getToken());

        $this->cartService->createNew($token);
        $cart = $this->cartService->getCart($salesChannelContext->getToken(), $salesChannelContext);

        $this->addLineItems($cart, $salesChannelContext, $shareBasketEntity);

        $restoredCart = $this->cartService->recalculate($cart, $salesChannelContext);
        $restoredCart->addErrors(...array_values($cart->getErrors()->getPersistent()->getElements()));

        return $restoredCart;
    }

    /**
     * @return array<mixed>
     */
    public function prepareLineItems(SalesChannelContext $salesChannelContext): array
    {
        $cart = $this->cartService->getCart($salesChannelContext->getToken(), $salesChannelContext);

        $lineItems = [];

        foreach ($cart->getLineItems() as $lineItem) {
            $identifier = false;

            if ($lineItem->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE) {
                $identifier = $lineItem->getPayloadValue('productNumber');
            }

            if ($lineItem->getType() === PromotionProcessor::LINE_ITEM_TYPE) {
                $identifier = $lineItem->getPayloadValue('code');
            }

            $shareBasketLineItem = [
                'identifier' => $identifier,
                'lineItemIdentifier' => $lineItem->getId(),
                'quantity' => $lineItem->getQuantity(),
                'type' => $lineItem->getType(),
                'removable' => $lineItem->isRemovable(),
                'stackable' => $lineItem->isStackable(),
                'payload' => null,
            ];

            $event = $this->eventDispatcher->dispatch(
                new ShareBasketPrepareLineItemEvent($shareBasketLineItem, $lineItem, $salesChannelContext, $cart),
                ShareBasketPrepareLineItemEvent::class,
            );

            $shareBasketLineItem = $event->getShareBasketLineItem();

            if (!$shareBasketLineItem['identifier']) {
                continue;
            }

            $lineItems[] = $shareBasketLineItem;
        }

        usort($lineItems, static fn (array $a, array $b): int => strcmp($a['identifier'], $b['identifier']));

        return [
            'basketId' => $this->generateShareBasketId(),
            'hash' => sha1(serialize($lineItems) . $salesChannelContext->getSalesChannelId()),
            'salesChannelId' => $salesChannelContext->getSalesChannel()->getId(),
            'lineItems' => $lineItems,
        ];
    }

    public function cleanup(): ?EntityWrittenContainerEvent
    {
        $months = (int) $this->systemConfigService->get('FroshPlatformShareBasket.config.interval');
        if ($months < 1) {
            $months = self::DEFAULT_CLEANUP_INTERVAL_IN_MONTHS;
        }

        $dateTime = new \DateTime();
        $dateTime->modify(\sprintf('-%s months', $months));

        $criteria = new Criteria();
        $criteria->addFilter(new RangeFilter(
            'createdAt',
            [
                RangeFilter::LTE => $dateTime->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ],
        ));

        $criteria->addAssociation('lineItems');

        $this->eventDispatcher->dispatch(
            new ShareBasketCleanupCriteriaEvent($criteria),
            ShareBasketCleanupCriteriaEvent::class,
        );

        $context = new Context(new SystemSource());
        $shareBasketEntities = $this->froshShareBasketRepository->searchIds($criteria, $context);

        if (($ids = $shareBasketEntities->getIds()) === []) {
            return null;
        }

        $ids = array_map(static fn ($id) => ['id' => $id], $ids);

        return $this->froshShareBasketRepository->delete($ids, $context);
    }

    private function addLineItems(
        Cart $cart,
        SalesChannelContext $salesChannelContext,
        ShareBasketEntity $shareBasketEntity,
    ): void {
        $lineItems = [];
        foreach ($shareBasketEntity->getLineItems() ?? [] as $shareBasketLineItemEntity) {
            try {
                $this->eventDispatcher->dispatch(
                    $event = new ShareBasketAddLineItemEvent($cart, $salesChannelContext, $shareBasketLineItemEntity),
                    ShareBasketAddLineItemEvent::class,
                );

                if ($event->getLineItem() !== null) {
                    $lineItems[] = $event->getLineItem();
                }

                if ($shareBasketLineItemEntity->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE) {
                    $product = $this->addProduct($salesChannelContext, $shareBasketLineItemEntity);

                    if ($product !== null) {
                        $lineItems[] = $product;
                    }
                }

                if ($shareBasketLineItemEntity->getType() === PromotionProcessor::LINE_ITEM_TYPE) {
                    $promotion = $this->addPromotion($salesChannelContext, $shareBasketLineItemEntity);
                    $lineItems[$promotion->getId()] = $promotion;
                }
            } catch (\Exception $exception) {
                $this->logger->error('Could not restore a line item of a shared basket', [
                    'lineItemIdentifier' => $shareBasketLineItemEntity->getLineItemIdentifier(),
                    'exception' => $exception,
                ]);
            }
        }

        $this->addLineItemsToCart($cart, $lineItems, $salesChannelContext);
    }

    /**
     * @param array<LineItem> $lineItems
     */
    private function addLineItemsToCart(Cart $cart, array $lineItems, SalesChannelContext $salesChannelContext): void
    {
        try {
            $this->addOrRollBack($cart, $lineItems, $salesChannelContext);

            return;
        } catch (\Exception $exception) {
            $batchException = $exception;
        }

        $failures = [];
        foreach ($lineItems as $lineItem) {
            try {
                $this->addOrRollBack($cart, [$lineItem], $salesChannelContext);
            } catch (\Exception $exception) {
                $failures[] = ['lineItemId' => $lineItem->getId(), 'exception' => $exception];
            }
        }

        if ($cart->getLineItems()->count() === 0) {
            throw $batchException;
        }

        $this->logger->warning('Could not add all line items of a shared basket at once', ['exception' => $batchException]);

        foreach ($failures as $failure) {
            $this->logger->error('Could not add a line item of a shared basket to the cart', $failure);
        }
    }

    /**
     * @param array<LineItem> $lineItems
     */
    private function addOrRollBack(Cart $cart, array $lineItems, SalesChannelContext $salesChannelContext): void
    {
        $previousLineItems = clone $cart->getLineItems();

        try {
            $clonedLineItems = array_map(static fn (LineItem $lineItem): LineItem => clone $lineItem, $lineItems);
            $this->cartService->add($cart, $clonedLineItems, $salesChannelContext);
        } catch (\Exception $exception) {
            $cart->setLineItems($previousLineItems);

            throw $exception;
        }
    }

    /**
     * @param array<mixed> $data
     */
    private function persistCart(Request $request, SalesChannelContext $salesChannelContext, array $data, int $attempts = 0): ?string
    {
        try {
            $id = Uuid::randomHex();
            $data['id'] = $id;
            $result = $this->froshShareBasketRepository->create([$data], $salesChannelContext->getContext());

            $this->persistSavedCartToCustomer($id, $salesChannelContext);
        } catch (\Exception $exception) {
            ++$attempts;
            if ($attempts >= self::MAX_PERSIST_ATTEMPTS) {
                $this->logger->error('Could not persist a shared basket', ['exception' => $exception]);

                return null;
            }

            $data['basketId'] = $this->generateShareBasketId();

            return $this->persistCart($request, $salesChannelContext, $data, $attempts);
        }

        $event = $result->getEventByEntityName(ShareBasketDefinition::ENTITY_NAME);

        if (!$event instanceof EntityWrittenEvent) {
            return null;
        }

        $data = $event->getPayloads()[0];
        $request->getSession()->set('froshShareBasketHash', $data['hash']);

        return $this->generateBasketUrl($data['basketId']);
    }

    private function persistSavedCartToCustomer(string $shareBasketId, SalesChannelContext $salesChannelContext): void
    {
        $customerId = $salesChannelContext->getCustomerId();
        if ($customerId === null) {
            return;
        }

        $this->shareBasketCustomerRepository->upsert([[
            'shareBasketId' => $shareBasketId,
            'customerId' => $customerId,
        ]], $salesChannelContext->getContext());
    }

    private function generateBasketUrl(string $basketId): string
    {
        return $this->router->generate(
            'frontend.frosh.share-basket.load',
            ['basketId' => $basketId],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }

    private function generateShareBasketId(): string
    {
        $characters = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz-_';
        $basketId = '';
        for ($i = 0; $i < 11; ++$i) {
            try {
                $basketId .= $characters[random_int(0, 63)];
            } catch (\Exception) {
            }
        }

        return $basketId;
    }

    private function addProduct(
        SalesChannelContext $salesChannelContext,
        ShareBasketLineItemEntity $shareBasketLineItemEntity,
    ): ?LineItem {
        $productId = $this->getProductIdByNumber($shareBasketLineItemEntity->getIdentifier(), $salesChannelContext);

        if ($productId === null) {
            return null;
        }

        $lineItem = new LineItem(
            $shareBasketLineItemEntity->getLineItemIdentifier(),
            $shareBasketLineItemEntity->getType(),
            $productId,
            $shareBasketLineItemEntity->getQuantity(),
        );
        $this->setPayloadValues($shareBasketLineItemEntity->getPayload() ?? [], $lineItem);
        $lineItem->setStackable($shareBasketLineItemEntity->isStackable());
        $lineItem->setRemovable($shareBasketLineItemEntity->isRemovable());
        $lineItem->setPayload(['id' => $productId]);

        $this->eventDispatcher->dispatch(
            new ShareBasketLineItemCreatedEvent($lineItem, $shareBasketLineItemEntity, $salesChannelContext),
        );

        return $lineItem;
    }

    private function addPromotion(
        SalesChannelContext $salesChannelContext,
        ShareBasketLineItemEntity $shareBasketLineItemEntity,
    ): LineItem {
        return $this->promotionLineItemFactory->create(
            ['referencedId' => $shareBasketLineItemEntity->getIdentifier()],
            $salesChannelContext,
        );
    }

    private function getProductIdByNumber(string $number, SalesChannelContext $salesChannelContext): ?string
    {
        $criteria = new Criteria();
        $criteria->setLimit(1);
        $criteria->addFilter(new EqualsFilter('productNumber', $number));

        return $this->productRepository->searchIds($criteria, $salesChannelContext)->firstId();
    }

    /**
     * @param array<mixed> $payload
     */
    private function setPayloadValues(array $payload, LineItem $lineItem): void
    {
        foreach ($payload as $key => $value) {
            try {
                $lineItem->setPayloadValue($key, $value);
            } catch (\Exception) {
                // do nothing
            }
        }
    }
}
