<?php

namespace Database\Factories;

use App\Models\CustomField;
use App\Models\CustomFieldset;
use Illuminate\Database\Eloquent\Factories\Factory;

class CustomFieldsetFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<CustomFieldset>
     */
    protected $model = CustomFieldset::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'name' => $this->faker->unique()->catchPhrase(),
        ];
    }

    public function mobile()
    {
        return $this->state(function (): array {
            return [
                'name' => 'Mobile Devices',
            ];
        });
    }

    public function computer()
    {
        return $this->state(function (): array {
            return [
                'name' => 'Laptops and Desktops',
            ];
        });
    }

    public function hasEncryptedCustomField(?CustomField $field = null)
    {
        return $this->afterCreating(function (CustomFieldset $fieldset) use ($field): void {
            $field = $field ?? CustomField::factory()->testEncrypted()->create();

            $fieldset->fields()->attach($field, ['order' => '1', 'required' => false]);
        });
    }

    public function hasMultipleCustomFields(?array $fields = null): self
    {
        return $this->afterCreating(function (CustomFieldset $fieldset) use ($fields): void {
            if (empty($fields)) {
                $mac_address = CustomField::factory()->macAddress()->create();
                $ram = CustomField::factory()->ram()->create();
                $cpu = CustomField::factory()->cpu()->create();

                $fieldset->fields()->attach($mac_address, ['order' => '1', 'required' => false]);
                $fieldset->fields()->attach($ram, ['order' => '2', 'required' => false]);
                $fieldset->fields()->attach($cpu, ['order' => '3', 'required' => false]);
            } else {
                foreach ($fields as $field) {
                    $fieldset->fields()->attach($field, ['order' => '1', 'required' => false]);
                }
            }
        });
    }
}
