<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

// Joomla loads this provider while installing the component, before its
// extension namespaces are registered with the autoloader. On a normal
// request the namespaces resolve already, so only register the fallback
// paths when the component's own classes cannot be autoloaded yet.
if (!class_exists('Vcmb\\Component\\BreezingformsNG\\Administrator\\Extension\\BreezingFormsNGComponent')) {
    $packageRoot = dirname(__DIR__, 4);
    \JLoader::registerNamespace(
        'Vcmb\\Component\\BreezingformsNG\\Administrator',
        dirname(__DIR__) . '/src',
    );
    \JLoader::registerNamespace(
        'Vcmb\\Component\\BreezingformsNG\\Site',
        $packageRoot . '/components/com_breezingformsng/src',
    );
}

use Joomla\CMS\Categories\CategoryFactoryInterface;
use Joomla\CMS\Extension\Service\Provider\CategoryFactory;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\Router\RouterFactoryInterface;
use Joomla\CMS\Dispatcher\ComponentDispatcherFactoryInterface;
use Joomla\CMS\Extension\ComponentInterface;
use Joomla\CMS\Extension\Service\Provider\ComponentDispatcherFactory;
use Joomla\CMS\Extension\Service\Provider\MVCFactory;
use Joomla\CMS\Extension\Service\Provider\RouterFactory;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Http\HttpFactory;
use Vcmb\Component\BreezingformsNG\Administrator\Extension\BreezingFormsNGComponent;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\CaptchaCallback;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\FlashUploadCallback;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\OptCallback;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\PayPalCallback;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\PaymentDownloadFilePolicy;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\PaymentDownloadPolicy;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\PaymentDownloadService;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\PaymentFormLoader;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\PaymentRecordService;
use Vcmb\Component\BreezingformsNG\Site\Service\Callback\StripeCallback;
use Vcmb\Component\BreezingformsNG\Site\Service\EngineDispatcher;
use Vcmb\Component\BreezingformsNG\Site\Service\FormRenderer;
use Vcmb\Component\BreezingformsNG\Site\Service\Runtime\RequestParameterParser;
use Vcmb\Component\BreezingformsNG\Site\Service\Support\RedirectHelper;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\FlashUploadSizeValidator;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadFileCleaner;
use Vcmb\Component\BreezingformsNG\Site\Service\Payment\PaymentProviderRegistry;

return new class implements ServiceProviderInterface
{
    #[\Override]
    public function register(Container $container): void
    {
        $namespace = 'Vcmb\\Component\\BreezingformsNG';
        // Only the web services below need the CMS application: resolving it when
        // one of them is created keeps the component bootable from the console,
        // where the installer runs `cli/joomla.php extension:install`.
        $cmsApplication = static function (): CMSApplication {
            $application = Factory::getApplication();

            if (!$application instanceof CMSApplication) {
                throw new \RuntimeException(Text::_('JERROR_AN_ERROR_HAS_OCCURRED'));
            }

            return $application;
        };

        $container->registerServiceProvider(new CategoryFactory($namespace));
        $container->registerServiceProvider(new MVCFactory($namespace));
        $container->registerServiceProvider(new ComponentDispatcherFactory($namespace));
        $container->registerServiceProvider(new RouterFactory($namespace));

        $container->set(
            RequestParameterParser::class,
            static fn(): RequestParameterParser => new RequestParameterParser(),
        );

        $container->share(
            PaymentDownloadPolicy::class,
            static fn(): PaymentDownloadPolicy => new PaymentDownloadPolicy(),
        );

        $container->share(
            PaymentRecordService::class,
            static function (Container $container): PaymentRecordService {
                return new PaymentRecordService(self::getService($container, DatabaseInterface::class));
            },
        );

        $container->share(
            PaymentProviderRegistry::class,
            static fn(): PaymentProviderRegistry => new PaymentProviderRegistry(),
        );

        $container->share(
            PaymentFormLoader::class,
            static function (Container $container): PaymentFormLoader {
                return new PaymentFormLoader(self::getService($container, DatabaseInterface::class));
            },
        );

        $container->share(
            PaymentDownloadService::class,
            static function (Container $container) use ($cmsApplication): PaymentDownloadService {
                return new PaymentDownloadService(
                    $cmsApplication(),
                    $container->get(DatabaseInterface::class),
                    $container->get(PaymentFormLoader::class),
                    $container->get(RedirectHelper::class),
                    $container->get(PaymentDownloadPolicy::class),
                    $container->get(PaymentDownloadFilePolicy::class),
                );
            },
        );

        $container->share(
            PaymentDownloadFilePolicy::class,
            static function () use ($cmsApplication): PaymentDownloadFilePolicy {
                return PaymentDownloadFilePolicy::forSite($cmsApplication());
            },
        );

        $container->share(
            RedirectHelper::class,
            static function () use ($cmsApplication): RedirectHelper {
                return new RedirectHelper($cmsApplication());
            },
        );

        $container->set(
            FlashUploadSizeValidator::class,
            static fn(): FlashUploadSizeValidator => new FlashUploadSizeValidator(),
        );

        $container->set(
            UploadFileCleaner::class,
            static fn(): UploadFileCleaner => new UploadFileCleaner(),
        );

        $container->set(
            FormRenderer::class,
            static function (Container $container) use ($cmsApplication): FormRenderer {
                return new FormRenderer(
                    $cmsApplication(),
                    self::getService($container, DatabaseInterface::class),
                    self::getService($container, MailerFactoryInterface::class),
                    self::getService($container, CacheControllerFactoryInterface::class),
                    self::getService($container, RequestParameterParser::class),
                    self::getService($container, UploadFileCleaner::class),
                );
            }
        );

        $container->set(
            CaptchaCallback::class,
            static function () use ($cmsApplication): CaptchaCallback {
                return new CaptchaCallback($cmsApplication());
            },
        );

        $container->set(
            PayPalCallback::class,
            static function (Container $container) use ($cmsApplication): PayPalCallback {
                return new PayPalCallback(
                    $cmsApplication(),
                    $container->get(PaymentFormLoader::class),
                    $container->get(PaymentRecordService::class),
                    $container->get(RedirectHelper::class),
                    $container->get(PaymentDownloadService::class),
                    (new HttpFactory())->getHttp(),
                );
            }
        );

        $container->set(
            StripeCallback::class,
            static function (Container $container) use ($cmsApplication): StripeCallback {
                self::getService($container, PaymentProviderRegistry::class)->discover($cmsApplication());

                return new StripeCallback(
                    $cmsApplication(),
                    $container->get(DatabaseInterface::class),
                    $container->get(PaymentFormLoader::class),
                    $container->get(PaymentRecordService::class),
                    $container->get(RedirectHelper::class),
                    $container->get(PaymentDownloadService::class),
                    $container->get(PaymentProviderRegistry::class),
                );
            }
        );

        $container->set(
            FlashUploadCallback::class,
            static function (Container $container) use ($cmsApplication): FlashUploadCallback {
                return new FlashUploadCallback(
                    $cmsApplication(),
                    self::getService($container, DatabaseInterface::class),
                    self::getService($container, FlashUploadSizeValidator::class),
                );
            }
        );

        $container->set(
            OptCallback::class,
            static function (Container $container) use ($cmsApplication): OptCallback {
                return new OptCallback(
                    $cmsApplication(),
                    self::getService($container, DatabaseInterface::class),
                );
            }
        );

        $container->set(
            EngineDispatcher::class,
            static function (Container $container): EngineDispatcher {
                return new EngineDispatcher(
                    Factory::getApplication()->getInput(),
                    static function () use ($container): FormRenderer {
                        return self::getService($container, FormRenderer::class);
                    },
                    static function () use ($container): CaptchaCallback {
                        return self::getService($container, CaptchaCallback::class);
                    },
                    static function () use ($container): PayPalCallback {
                        return self::getService($container, PayPalCallback::class);
                    },
                    static function () use ($container): StripeCallback {
                        return self::getService($container, StripeCallback::class);
                    },
                    static function () use ($container): FlashUploadCallback {
                        return self::getService($container, FlashUploadCallback::class);
                    },
                    static function () use ($container): OptCallback {
                        return self::getService($container, OptCallback::class);
                    },
                );
            }
        );

        $container->set(
            ComponentInterface::class,
            static function (Container $container): ComponentInterface {
                $component = new BreezingFormsNGComponent(
                    self::getService($container, ComponentDispatcherFactoryInterface::class)
                );

                $component->setCategoryFactory(self::getService($container, CategoryFactoryInterface::class));
                $component->setMVCFactory(self::getService($container, MVCFactoryInterface::class));
                $component->setRouterFactory(self::getService($container, RouterFactoryInterface::class));

                return $component;
            }
        );
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function getService(Container $container, string $class): object
    {
        $service = $container->get($class);

        if (!$service instanceof $class) {
            throw new \UnexpectedValueException('The container returned an invalid service.');
        }

        return $service;
    }
};
