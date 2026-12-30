<?php

namespace Tests\Feature;

use App\Models\Accessory;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use DomainException;
use Tests\TestCase;

class HierarchyAndQuantityIntegrityTest extends TestCase
{
    public function test_company_indenter_terminates_on_cyclic_parent_map(): void
    {
        $a = (object) ['id' => 1, 'name' => 'Alpha', 'image' => null];
        $b = (object) ['id' => 2, 'name' => 'Beta', 'image' => null];

        $map = [
            0 => [$a],
            1 => [$b],
            2 => [$a],
        ];

        $result = Company::indenter($map);
        $this->assertCount(2, $result);
        $this->assertSame([1, 2], array_map(fn ($row) => $row->id, $result));
    }

    public function test_location_indenter_terminates_on_cyclic_parent_map(): void
    {
        $a = (object) ['id' => 10, 'name' => 'Building A', 'image' => null];
        $b = (object) ['id' => 20, 'name' => 'Building B', 'image' => null];

        $map = [
            0 => [$a],
            10 => [$b],
            20 => [$a],
        ];

        $result = Location::indenter($map);
        $this->assertCount(2, $result);
        $this->assertSame([10, 20], array_map(fn ($row) => $row->id, $result));
    }

    public function test_company_and_location_reject_soft_deleted_parent(): void
    {
        $deletedCompany = Company::factory()->create();
        $deletedCompany->delete();

        $childCompany = new Company([
            'name' => 'Child Co',
            'parent_id' => $deletedCompany->id,
        ]);
        $this->assertFalse($childCompany->isValid());
        $this->assertArrayHasKey('parent_id', $childCompany->getErrors()->toArray());

        $deletedLocation = Location::factory()->create();
        $deletedLocation->delete();

        $childLocation = new Location([
            'name' => 'Child Loc',
            'parent_id' => $deletedLocation->id,
        ]);
        $this->assertFalse($childLocation->isValid());
        $this->assertArrayHasKey('parent_id', $childLocation->getErrors()->toArray());
    }

    public function test_adjust_quantity_rejects_int32_overflow(): void
    {
        $admin = User::factory()->superuser()->create();
        $this->actingAs($admin);

        $accessory = Accessory::factory()->create(['qty' => 5]);

        $this->expectException(DomainException::class);
        $accessory->adjustQuantity(2147483647, 'overflow check');
    }

    public function test_company_save_and_delete_flush_company_ids_cache(): void
    {
        $parent = Company::factory()->create();
        $initial = Company::reachableCompanyIds($parent->id);
        $this->assertSame([$parent->id], $initial);

        $cache = new \ReflectionProperty(Company::class, 'companyIdsCache');
        $cache->setValue(null, [999 => [$parent->id]]);

        $child = Company::factory()->create(['parent_id' => $parent->id]);
        $this->assertSame([], $cache->getValue());
        $afterCreate = Company::reachableCompanyIds($parent->id);
        $this->assertContains($child->id, $afterCreate);

        $cache->setValue(null, [999 => [$parent->id, $child->id]]);
        $child->delete();
        $this->assertSame([], $cache->getValue());
        $afterDelete = Company::reachableCompanyIds($parent->id);
        $this->assertNotContains($child->id, $afterDelete);
    }
}
