<?php

declare(strict_types=1);

namespace Frosh\ShareBasket\Services;

use Frosh\ShareBasket\Core\Content\ShareBasket\ShareBasketCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

interface PaginatedCustomerShareBasketServiceInterface extends CustomerShareBasketServiceInterface
{
    /**
     * @return EntitySearchResult<ShareBasketCollection>|null
     */
    public function loadPaginatedCustomerCarts(SalesChannelContext $salesChannelContext, int $page): ?EntitySearchResult;
}
