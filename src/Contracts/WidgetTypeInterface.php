<?php

namespace Lle\DashboardBundle\Contracts;

interface WidgetTypeInterface
{
    public function getId(): ?int;

    public function render(): ?string;

    public function getWidth(): ?int;

    public function getType(): ?string;

    public function getName(): ?string;

    public function getTitle(): ?string;

    public function supports(): ?bool;

    public function getRole(): string;

    public function getCacheKey(): ?string;

    public function getCacheTimeout(): ?int;

    public function getTemplateForPrint(): string;

    public function getDataForPrint(): array;

    public function getCssTagsForPrint(): array;

    public function getJsTagsForPrint(): array;
}
