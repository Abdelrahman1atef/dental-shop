<?php

namespace Tests\Architecture;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

final class ArchitectureRules
{
    /** @return list<string> */
    public static function scan(string $root): array
    {
        $app = $root.DIRECTORY_SEPARATOR.'app';
        if (! is_dir($app)) {
            throw new RuntimeException('ARCH-BE-001 missing backend/app source root');
        }

        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($app)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);
        if ($files === []) {
            throw new RuntimeException('ARCH-BE-001 zero backend PHP source files discovered');
        }
        $routedControllers = array_fill_keys(self::routeControllerFiles($root), true);

        $violations = [];
        foreach ($files as $file) {
            $relative = str_replace($root.DIRECTORY_SEPARATOR, '', $file);
            try {
                $parser = (new ParserFactory)->createForNewestSupportedVersion();
                $ast = $parser->parse((string) file_get_contents($file));
                if ($ast === null) {
                    throw new RuntimeException('empty parsed source');
                }
                $traverser = new NodeTraverser;
                $traverser->addVisitor(new NameResolver(null, ['preserveOriginalNames' => true]));
                $traverser->addVisitor(new class($relative, $violations, $routedControllers) extends NodeVisitorAbstract
                {
                    public function __construct(private string $relative, private array &$violations, private array $routedControllers) {}

                    public function enterNode(Node $node): ?int
                    {
                        if ($node instanceof Namespace_) {
                            $expected = ArchitectureRules::expectedNamespace($this->relative);
                            if ($expected !== null && $node->name?->toString() !== $expected) {
                                $this->violations[] = 'ARCH-BE-003 '.$this->relative.':'.$node->getStartLine().' namespace does not match PSR-4 path (expected '.$expected.')';
                            }
                        }
                        if (ArchitectureRules::isBusiness($this->relative) && $node instanceof Name) {
                            $resolved = $node->getAttribute('resolvedName');
                            $name = $resolved instanceof Name ? $resolved->toString() : $node->toString();
                            if (str_starts_with($name, 'App\\Http\\Controllers\\')
                                || in_array($name, ['Illuminate\\Http\\Request', 'Illuminate\\Http\\JsonResponse', 'Symfony\\Component\\HttpFoundation\\Response'], true)) {
                                $this->violations[] = 'ARCH-BE-004 '.$this->relative.':'.$node->getStartLine().' business service depends on HTTP/controller concerns ('.$name.')';
                            }
                        }
                        // A controller holds $authorization, so the identity behind the request is provided, not written:
                        // nineteen copies in two shapes are how PickReadController came to have none and answer 500.
                        if ($node instanceof ClassMethod && strtolower($node->name->toString()) === 'identity'
                            && str_ends_with(str_replace('\\', '/', $this->relative), 'Controller.php')) {
                            $this->violations[] = 'ARCH-BE-007 '.$this->relative.':'.$node->getStartLine().' defines identity(); use ProvidesAdminIdentity instead of a copy';
                        }
                        if (ArchitectureRules::isHttpController($this->relative,
                            isset($this->routedControllers[str_replace('\\', '/', $this->relative)]))
                            && $node instanceof ClassMethod && $node->isPublic() && $node->stmts !== null) {
                            $detector = new class extends NodeVisitorAbstract
                            {
                                public bool $transaction = false;

                                public bool $locking = false;

                                public int $writes = 0;

                                public function enterNode(Node $candidate): ?int
                                {
                                    if ($candidate instanceof StaticCall && $candidate->class instanceof Name && $candidate->name instanceof Identifier) {
                                        $class = strtolower($candidate->class->toString());
                                        $method = strtolower($candidate->name->toString());
                                        if (in_array(strtolower($class), ['db', 'illuminate\\support\\facades\\db'], true)
                                            && in_array(strtolower($method), ['transaction', 'begintransaction', 'commit', 'rollback'], true)) {
                                            $this->transaction = true;
                                        }
                                    }
                                    if ($candidate instanceof MethodCall && $candidate->name instanceof Identifier
                                        && in_array(strtolower($candidate->name->toString()), ['lockforupdate', 'insert', 'insertorignore', 'upsert', 'update', 'delete'], true)) {
                                        $method = strtolower($candidate->name->toString());
                                        $this->locking = $this->locking || $method === 'lockforupdate';
                                        if (in_array($method, ['insert', 'insertorignore', 'upsert', 'update', 'delete'], true)) {
                                            $this->writes++;
                                        }
                                    }

                                    return null;
                                }
                            };
                            $nested = new NodeTraverser;
                            $nested->addVisitor($detector);
                            $nested->traverse($node->stmts);
                            // Reads and single-record descriptive CRUD often use
                            // a transaction for consistent projection. Treat a
                            // controller method as a command boundary only when
                            // it coordinates multiple writes, or locks and a
                            // write together (the usual inventory/approval risk).
                            if (($detector->transaction && $detector->writes > 1)
                                || ($detector->locking && $detector->writes > 1)
                                || $detector->writes > 2) {
                                $this->violations[] = 'ARCH-BE-005 '.$this->relative.'::'.$node->name->toString().':'.$node->getStartLine().' coordinates transaction='.($detector->transaction ? 'true' : 'false').', lock='.($detector->locking ? 'true' : 'false').', writes='.$detector->writes.'; delegate nontrivial commands to a cohesive service';
                            }
                        }

                        return null;
                    }
                });
                $traverser->traverse($ast);
            } catch (Throwable $error) {
                $violations[] = 'ARCH-BE-002 '.$relative.': '.$error->getMessage();
            }
        }

        return ['files='.count($files), ...array_values(array_unique($violations))];
    }

    public static function isBusiness(string $relative): bool
    {
        $normalized = str_replace('\\', '/', $relative);

        return str_contains($normalized, '/Services/') || str_contains($normalized, '/Domain/')
            || (str_starts_with($normalized, 'app/') && preg_match('/(?:Service|Action|Command)\.php$/', $normalized) === 1);
    }

    public static function isHttpController(string $relative, bool $registeredRouteController = false): bool
    {
        $normalized = str_replace('\\', '/', $relative);

        return $registeredRouteController || str_contains($normalized, '/Http/Controllers/')
            || (str_starts_with($normalized, 'app/') && preg_match('/Controller\.php$/', $normalized) === 1);
    }

    /** Resolve controller identities from actual route declarations plus conventional names. */
    public static function routeControllerFiles(string $root): array
    {
        $routes = $root.DIRECTORY_SEPARATOR.'routes';
        if (! is_dir($routes)) {
            return [];
        }
        $paths = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($routes)) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            try {
                $ast = (new ParserFactory)->createForNewestSupportedVersion()->parse((string) file_get_contents($file->getPathname()));
                if ($ast === null) {
                    continue;
                }
                $traverser = new NodeTraverser;
                $traverser->addVisitor(new NameResolver(null, ['preserveOriginalNames' => true]));
                $collector = new class($paths, $root) extends NodeVisitorAbstract
                {
                    public function __construct(private array &$paths, private string $root) {}

                    public function leaveNode(Node $node): ?int
                    {
                        $class = null;
                        if ($node instanceof MethodCall && $node->name instanceof Identifier && strtolower($node->name->toString()) === 'controller') {
                            $class = $node->args[0]->value ?? null;
                        } elseif ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
                            $routeCall = str_ends_with(strtolower($node->class->toString()), 'route');
                            $method = strtolower($node->name->toString());
                            if ($routeCall && $method === 'controller') {
                                $class = $node->args[0]->value ?? null;
                            } elseif ($routeCall) {
                                foreach ($node->args as $argument) {
                                    $action = $argument->value;
                                    if ($action instanceof Array_ && isset($action->items[0], $action->items[1])
                                        && $action->items[0]->value instanceof ClassConstFetch
                                        && $action->items[1]->value instanceof String_) {
                                        $class = $action->items[0]->value;
                                        break;
                                    }
                                }
                            }
                        }
                        if ($class instanceof ClassConstFetch && $class->name instanceof Identifier
                            && strtolower($class->name->toString()) === 'class' && $class->class instanceof Name) {
                            $resolved = $class->class->getAttribute('resolvedName');
                            $name = $resolved instanceof Name ? $resolved->toString() : $class->class->toString();
                            if (str_starts_with($name, 'App\\')) {
                                $relative = 'app/'.str_replace('\\', '/', substr($name, 4)).'.php';
                                $absolute = $this->root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
                                if (is_file($absolute)) {
                                    $this->paths[$relative] = true;
                                }
                            }
                        }

                        return null;
                    }
                };
                $traverser->addVisitor($collector);
                $traverser->traverse($ast);
            } catch (Throwable $error) {
                throw new RuntimeException('ARCH-BE-006 route controller discovery failed for '.$file->getPathname().': '.$error->getMessage(), previous: $error);
            }
        }

        $result = array_keys($paths);
        sort($result);

        return $result;
    }

    public static function expectedNamespace(string $relative): ?string
    {
        $normalized = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
        if (! str_starts_with($normalized, 'app/')) {
            return null;
        }
        $parts = explode('/', substr($normalized, 4));
        array_pop($parts);

        return 'App'.($parts === [] ? '' : '\\'.implode('\\', $parts));
    }
}
