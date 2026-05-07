<?php

namespace Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class ReepTest extends TestCase
{
    public function testReep(): void
    {
        // Arrange
        $value = true;

        // Act
        $result = $value;

        // Assert
        $this->assertTrue($result);
    }
}
