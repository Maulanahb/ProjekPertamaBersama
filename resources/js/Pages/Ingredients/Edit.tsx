import AppLink from '@/Components/Navigation/AppLink';
import Icon from '@/Components/Ui/Icon';
import ErpLayout from '@/Layouts/ErpLayout';
import IngredientForm from '@/Pages/Ingredients/IngredientForm';
import type { IngredientEditProps } from '@/types/ingredient';

export default function Edit({
    ingredient,
    commonCategories,
}: IngredientEditProps) {
    return (
        <ErpLayout title={`Edit Bahan Baku: ${ingredient.name}`}>
            <div className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <nav
                        className="flex items-center gap-2 text-small font-medium"
                        aria-label="Navigasi lokasi"
                    >
                        <AppLink
                            href={route('ingredients.index')}
                            routeName="ingredients.index"
                            className="text-muted transition hover:text-primary"
                        >
                            Daftar Bahan Baku
                        </AppLink>
                        <Icon
                            name="chevron-right"
                            className="h-3.5 w-3.5 text-muted"
                        />
                        <span className="text-primary">Edit Bahan Baku</span>
                    </nav>

                    <div className="mt-2 flex flex-wrap items-center gap-3">
                        <h1 className="text-2xl font-semibold text-ink">
                            Edit Bahan Baku: {ingredient.name}
                        </h1>
                    </div>
                </div>

                <AppLink
                    href={route('ingredients.show', ingredient.id)}
                    routeName="ingredients.show"
                    className="inline-flex min-h-8 items-center gap-2 rounded-input border border-outline bg-white px-4 py-2.5 text-label uppercase text-ink transition hover:bg-primary/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2"
                >
                    <Icon name="arrow-left" className="h-4 w-4" />
                    Kembali ke Detail
                </AppLink>
            </div>

            <IngredientForm
                mode="edit"
                ingredient={ingredient}
                commonCategories={commonCategories}
            />
        </ErpLayout>
    );
}
