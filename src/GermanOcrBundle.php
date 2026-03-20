<?php

declare(strict_types=1);

namespace GermanOcr\SymfonyBundle;

use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

class GermanOcrBundle extends AbstractBundle
{
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
