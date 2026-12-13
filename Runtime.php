<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\Runtime;

use GalacticShrine\Translation\Contracts\ExceptionMessages;
use GalacticShrine\Ender\DependencyInjection\Container;
use GalacticShrine\Ender\DotEnv\DotEnv;

/** Entry-point agnostic application lifecycle (HTTP, console, worker). */
final class Runtime
{
    private readonly Container $Services;
    private bool $Booted = false;
    /** @var list<\Closure(self):void> */
    private array $BootCallbacks = [];
    /** @var list<\Closure(self):void> */
    private array $TerminationCallbacks = [];

    public function __construct(private readonly string $ProjectDirectory, ?Container $Services = null)
    {
        $this->Services = $Services ?? new Container();
    }

    public function OnBoot(\Closure $Callback): void
    {
        if ($this->Booted) {
            throw ExceptionMessages::Attach(
                new \LogicException('Runtime has already booted.'),
                'ender.runtime.already_started',
            );
        }
        $this->BootCallbacks[] = $Callback;
    }

    public function OnTerminate(\Closure $Callback): void { $this->TerminationCallbacks[] = $Callback; }

    /** @return array<string,string> */
    public function Boot(bool $LoadDotEnv = true): array
    {
        if ($this->Booted) { return []; }
        $Loaded = $LoadDotEnv ? (new DotEnv())->BootEnv($this->ProjectDirectory) : [];
        $this->Services->Set(self::class, $this);
        $this->Services->Set(Container::class, $this->Services);
        $this->Booted = true;
        try {
            foreach ($this->BootCallbacks as $Callback) { $Callback($this); }
        } catch (\Throwable $Error) {
            $this->Booted = false;
            throw $Error;
        }
        return $Loaded;
    }

    /** Run a console/HTTP/worker callback and always release lifecycle resources. */
    public function Execute(\Closure $Callback, bool $LoadDotEnv = true): mixed
    {
        $this->Boot($LoadDotEnv);
        try { return $Callback($this); }
        finally { $this->Terminate(); }
    }

    public function Terminate(): void
    {
        if (!$this->Booted) { return; }
        $FirstError = null;
        try {
            foreach (array_reverse($this->TerminationCallbacks) as $Callback) {
                try { $Callback($this); }
                catch (\Throwable $Error) { $FirstError ??= $Error; }
            }
        } finally { $this->Booted = false; }
        if ($FirstError !== null) { throw $FirstError; }
    }

    public function Services(): Container { return $this->Services; }
    public function ProjectDirectory(): string { return $this->ProjectDirectory; }
    public function IsBooted(): bool { return $this->Booted; }
}
