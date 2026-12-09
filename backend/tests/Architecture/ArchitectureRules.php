<?php

namespace Tests\Architecture;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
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
                $traverser->addVisitor(new class($relative, $violations) extends NodeVisitorAbstract {
                    public function __construct(private string $relative, private array &$violations) {}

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
                        if (ArchitectureRules::isHttpController($this->relative) && $node instanceof ClassMethod && $node->stmts !== null) {
                            $detector = new class extends NodeVisitorAbstract {
                                public bool $nontrivial = false;

                                public function enterNode(Node $candidate): ?int
                                {
                                    if ($candidate instanceof StaticCall && $candidate->class instanceof Name && $candidate->name instanceof Identifier) {
                                        $class = strtolower($candidate->class->toString());
                                        $method = strtolower($candidate->name->toString());
                                        if (in_array($class, ['db', 'illuminate\\support\\facades\\db'], true)
                                            && in_array($method, ['transaction', 'begintransaction', 'commit', 'rollBack'], true)) {
                                            $this->nontrivial = true;
                                        }
                                    }
                                    if ($candidate instanceof MethodCall && $candidate->name instanceof Identifier
                                        && in_array(strtolower($candidate->name->toString()), ['lockforupdate', 'insert', 'insertorignore', 'upsert', 'update', 'delete'], true)) {
                                        $this->nontrivial = true;
                                    }

                                    return null;
                                }
                            };
                            $nested = new NodeTraverser;
                            $nested->addVisitor($detector);
                            $nested->traverse($node->stmts);
                            if ($detector->nontrivial) {
                                $this->violations[] = 'ARCH-BE-005 '.$this->relative.':'.$node->getStartLine().' controller method owns a transaction, lock or persistence command; delegate it to a cohesive service';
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
        return str_contains($relative, DIRECTORY_SEPARATOR.'Services'.DIRECTORY_SEPARATOR)
            || str_contains($relative, DIRECTORY_SEPARATOR.'Domain'.DIRECTORY_SEPARATOR);
    }

    public static function isHttpController(string $relative): bool
    {
        return str_contains($relative, DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR);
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
