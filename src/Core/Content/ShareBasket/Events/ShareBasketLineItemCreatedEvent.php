<?php

declare(strict_types=1);

namespace Frosh\ShareBasket\Core\Content\ShareBasket\Events;

use Frosh\ShareBasket\Core\Content\ShareBasket\Aggregate\ShareBasketLineItem\ShareBasketLineItemEntity;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\EventDispatcher\Event;

class ShareBasketLineItemCreatedEvent extends Event
{
    public function __construct(
        private readonly LineItem $lineItem,
        private readonly ShareBasketLineItemEntity $shareBasketLineItemEntity,
        private readonly SalesChannelContext $salesChannelContext,
    ) {
    }

    public function getLineItem(): LineItem
    {
        return $this->lineItem;
    }

    public function getShareBasketLineItemEntity(): ShareBasketLineItemEntity
    {
        return $this->shareBasketLineItemEntity;
    }

    public function getSalesChannelContext(): SalesChannelContext
    {
        return $this->salesChannelContext;
    }
}
