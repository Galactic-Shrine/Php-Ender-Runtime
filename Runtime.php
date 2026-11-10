<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\Runtime;

use GalacticShrine\Ender\DependencyInjection\Container;
use GalacticShrine\Ender\Dotenv\Dotenv;

/** One application runtime, multiple entrypoints (HTTP, CLI, worker). */
final class Runtime
{
    private readonly Container $Services;
    private bool $Booted = false;

    public function __construct(private readonly string $ProjectDirectory, ?Container $Services = null)
    {
        $this->Services = $Services ?? new Container();
    }

    /** @return array<string,string> */
    public function Boot(bool $LoadDotenv = true): array
    {
        if ($this->Booted) { return []; }
        $Loaded = $LoadDotenv ? (new Dotenv())->BootEnv($this->ProjectDirectory) : [];
        $this->Services->Set(self::class, $this);
        $this->Services->Set(Container::class, $this->Services);
        $this->Booted = true;
        return $Loaded;
    }

    public function Services(): Container { return $this->Services; }
    public function ProjectDirectory(): string { return $this->ProjectDirectory; }
    public function IsBooted(): bool { return $this->Booted; }
}
