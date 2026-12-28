<?php

declare(strict_types=1);

namespace Frosh\ShareBasket\Services;

use Frosh\ShareBasket\Core\Content\ShareBasket\ShareBasketCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

readonly class CustomerShareBasketService implements PaginatedCustomerShareBasketServiceInterface
{
    private const CARTS_PER_PAGE = 10;

    /**
     * @param EntityRepository<ShareBasketCollection> $shareBasketRepository
     * @param EntityRepository<EntityCollection<Entity>> $shareBasketCustomerRepository
     */
    public function __construct(
        #[Autowire(service: 'frosh_share_basket.repository')]
        private EntityRepository $shareBasketRepository,
        #[Autowire(service: 'frosh_share_basket_customer.repository')]
        private EntityRepository $shareBasketCustomerRepository,
        private SystemConfigService $systemConfigService,
    ) {
    }

    public function loadCustomerCarts(SalesChannelContext $salesChannelContext): ?ShareBasketCollection
    {
        $customerId = $salesChannelContext->getCustomerId();
        if ($customerId === null) {
            return null;
        }

        $criteria = $this->createCustomerCartsCriteria($customerId, $salesChannelContext);

        return $this->shareBasketRepository->search($criteria, $salesChannelContext->getContext())->getEntities();
    }

    public function loadPaginatedCustomerCarts(SalesChannelContext $salesChannelContext, int $page): ?EntitySearchResult
    {
        $customerId = $salesChannelContext->getCustomerId();
        if ($customerId === null) {
            return null;
        }

        $lastPossiblePage = intdiv(\PHP_INT_MAX, self::CARTS_PER_PAGE);
        $page = min(max($page, 1), $lastPossiblePage);

        $criteria = $this->createCustomerCartsCriteria($customerId, $salesChannelContext);
        $criteria
            ->setLimit(self::CARTS_PER_PAGE)
            ->setOffset(($page - 1) * self::CARTS_PER_PAGE)
            ->setTotalCountMode(Criteria::TOTAL_COUNT_MODE_EXACT);

        return $this->shareBasketRepository->search($criteria, $salesChannelContext->getContext());
    }

    public function removeCustomerCart(string $id, SalesChannelContext $salesChannelContext): void
    {
        $customerId = $salesChannelContext->getCustomerId();
        if ($customerId === null) {
            return;
        }

        $this->shareBasketCustomerRepository->delete([
            [
                'shareBasketId' => $id,
                'customerId' => $customerId,
            ],
        ], $salesChannelContext->getContext());
    }

    private function createCustomerCartsCriteria(string $customerId, SalesChannelContext $salesChannelContext): Criteria
    {
        $criteria = new Criteria();
        $criteria
            ->addFilter(new EqualsFilter('customers.id', $customerId))
            ->addAssociation('lineItems.product.cover.media')
            ->addSorting(new FieldSorting('createdAt', FieldSorting::DESCENDING))
            ->addSorting(new FieldSorting('id'));

        if ($this->systemConfigService->getBool('FroshPlatformShareBasket.config.showCartsFromAllSalesChannels', $salesChannelContext->getSalesChannelId()) === false) {
            $criteria->addFilter(new EqualsFilter('salesChannelId', $salesChannelContext->getSalesChannelId()));
        }

        return $criteria;
    }
}
