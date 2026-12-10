<?php
declare(strict_types=1);
namespace Basic\Bootstrap;

use Basic\Contracts\Container\ContainerBuilderInterface;
use Basic\Contracts\Provider\BasicProviderInterface;
use Basic\Contracts\Template\TemplateEngine;
use Basic\Http\Controller\Contact;
use Basic\Http\Controller\Frontpage;
use Basic\Http\Controller\NewContact;
use Basic\Http\Controller\RecipeApiHealth;
use Basic\Http\Controller\RecipeExtraction;
use Basic\Http\Controller\AppAttestChallenge;
use Basic\Http\Controller\AppAttestRegistration;
use Basic\Http\Middleware\BasicMiddlewareHandler;
use Basic\Http\Middleware\RouteMiddleware;
use Basic\Http\Middleware\RecipeApiMiddleware;
use Basic\Http\Request\DTO\FrontpageRequestDTO;
use Basic\Http\Request\RequestDTOFactory;
use Basic\Http\Request\Validation\RequestDTONullableRule;
use Basic\Http\Request\Validation\RequestDTORequiredRule;
use Basic\Http\Request\Validation\RequestDTOTypeRule;
use Basic\Http\Request\Validation\RequestDTOValidator;
use Basic\Http\Request\Validation\RecipeImagesRule;
use Basic\Http\Response\Responder\HtmlResponder;
use Basic\Http\Response\Responder\JsonResponder;
use Basic\Http\Response\Responder\ResponderFactory;
use Basic\Http\Routing\RouteDispatcher;
use Basic\Http\Routing\Router;
use Basic\Infrastructure\Container\PhpDIAdapter;
use Basic\Infrastructure\Provider\HandlerProvider;
use Basic\Infrastructure\Provider\TemplateEngineProvider;
use Basic\Infrastructure\Provider\RecipeApiProvider;
use Basic\Infrastructure\Template\LatteEngine;
use Basic\Support\Facade\View;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Container\ContainerInterface;
use function DI\autowire;

class BootstrapApp
{
    private ContainerInterface $container;

    public function __construct()
    {
        $this->bootstrap();
    }

    public function run(): bool
    {
        $psr17Factory = new Psr17Factory();
        $creator = new ServerRequestCreator($psr17Factory, $psr17Factory, $psr17Factory, $psr17Factory);
        $server_request = $creator->fromGlobals();

        /** @var BasicMiddlewareHandler $requestHandler */
        $requestHandler = $this->container->get(BasicMiddlewareHandler::class);

        return (new SapiEmitter())->emit($requestHandler->handle($server_request));
    }

    private function bootstrap(): void
    {
        $builder = $this->getBuilderAdapter();

        $this->registerCoreDefinitions(builder: $builder);

        $this->registerProviders(builder: $builder);

        $this->container = $builder->build();

        $this->boot();
    }

    private function registerCoreDefinitions(ContainerBuilderInterface $builder): void
    {
        $builder->addDefinitions([
            // Controllers
            Frontpage::class => autowire(),
            Contact::class => autowire(),
            NewContact::class => autowire(),

            // Middleware & Routing
            RouteMiddleware::class => autowire(),
            RouteDispatcher::class => autowire(),
            Router::class => autowire(),
            BasicMiddlewareHandler::class => autowire(),

            // Request/Response
            ResponderFactory::class => autowire(),
            RequestDTOFactory::class => autowire(),
            FrontpageRequestDTO::class => autowire(), // not required for the RequestDTO's to be in the container, but you can for DI :)
            HtmlResponder::class => autowire(),
            JsonResponder::class => autowire(),

            // Validation
            RequestDTOValidator::class => function () {
                return new RequestDTOValidator(
                    new RequestDTONullableRule(),
                    new RequestDTORequiredRule(),
                    new RequestDTOTypeRule(),
                    new RecipeImagesRule(),
                );
            },

            // Template Engine (Default implementation, can be overridden by provider)
            TemplateEngine::class => function () {
                return new LatteEngine(
                    projectRoot: dirname(__DIR__, 2),
                    cacheDir: '/storage/cache/templates/',
                    templateDir: '/resources/templates/'
                );
            },
        ]);
    }

    private function bootMiddleware(): void
    {
        /** @var BasicMiddlewareHandler $request_handler */
        $request_handler = $this->container->get(BasicMiddlewareHandler::class);

        $request_handler->setMiddlewareStack([
            $this->container->get(RecipeApiMiddleware::class),
            $this->container->get(RouteMiddleware::class),
        ]);
    }

    private function bootRoutes(): void
    {
        /** @var Router $router */
        $router = $this->container->get(Router::class);

        // GET
        $router->get('/', fn() => $this->container->make(Frontpage::class));
        $router->get('/contact', fn() => $this->container->make(Contact::class));

        // POST
        $router->post('/contact', fn() => $this->container->make(NewContact::class));
        $router->get('/api/v1/health', fn() => $this->container->make(RecipeApiHealth::class));
        $router->post('/api/v1/recipe-extractions', fn() => $this->container->make(RecipeExtraction::class));
        $router->post('/api/v1/app-attest/challenges', fn() => $this->container->make(AppAttestChallenge::class));
        $router->post('/api/v1/app-attest/registrations', fn() => $this->container->make(AppAttestRegistration::class));
    }

    private function registerProviders(ContainerBuilderInterface $builder): void
    {
        $providers = $this->getProviders();

        foreach ($providers as $provider) {
            $provider->register(builder: $builder);
        }
    }

    private function bootFacades(): void
    {
        View::setInstance($this->container->get(TemplateEngine::class));
    }

    /**
     * @return array<int, BasicProviderInterface>
     */
    private function getProviders(): array
    {
        return [
            new HandlerProvider(),
            new TemplateEngineProvider(),
            new RecipeApiProvider(),
        ];
    }

    /**
     * Replace with another adapter if other PSR Container is wanted
     *
     * @return ContainerBuilderInterface
     */
    public function getBuilderAdapter(): ContainerBuilderInterface
    {
        return new PhpDIAdapter();
    }

    private function boot(): void
    {
        $this->bootMiddleware();
        $this->bootRoutes();
        $this->bootFacades();
    }


}
