<?php

declare(strict_types=1);

namespace Frosh\ShareBasket\Exception;

class ShareBasketNotFoundException extends \RuntimeException
{
    public function __construct(string $basketId)
    {
        parent::__construct(\sprintf('Could not find a shared basket with id %s', $basketId));
    }
}
