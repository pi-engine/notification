<?php

namespace Pi\Notification\Factory\Sender\SMS;

use Laminas\ServiceManager\Factory\FactoryInterface;
use Pi\Notification\Sender\SMS\FarazSms;
use Psr\Container\ContainerInterface;

class FarazSmsFactory implements FactoryInterface
{
    /**
     * @param ContainerInterface $container
     * @param string             $requestedName
     * @param null|array         $options
     *
     * @return FarazSms
     */
    public function __invoke(ContainerInterface $container, $requestedName, array $options = null): FarazSms
    {
        return new FarazSms();
    }
}
