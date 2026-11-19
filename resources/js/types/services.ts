export type CatalogCategory = {
    id: number;
    name: string;
    slug: string;
};

export type CatalogModality = {
    id: number;
    code: string;
    name: string;
};

export type CatalogService = {
    id: number;
    category_id: number;
    category: string | null;
    name: string;
    slug: string;
    description: string | null;
    problems_solved: string | null;
    included_work: string | null;
    excluded_work: string | null;
    requirements: string | null;
    estimated_duration_minutes: number | null;
    image_path: string | null;
    is_active: boolean;
    current_price: string | null;
    currency: string | null;
    modalities: CatalogModality[];
};

export type CatalogComboItem = {
    service_id: number;
    service: string | null;
    quantity: number;
};

export type CatalogCombo = {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    image_path: string | null;
    individual_price: string;
    promotional_price: string;
    discount_amount: string;
    starts_at: string | null;
    ends_at: string | null;
    is_active: boolean;
    items: CatalogComboItem[];
    modalities: CatalogModality[];
};

export type CatalogPromotion = {
    id: number;
    name: string;
    description: string | null;
    discount_type: string;
    discount_value: string;
    applies_to: string | null;
    category: string | null;
    services: Array<{ id: number; name: string }>;
};

export type HeroService = CatalogService & {
    hero_image: string | null;
};

export type ServiceCatalogProps = {
    categories: CatalogCategory[];
    services: CatalogService[];
    combos: CatalogCombo[];
    promotions: CatalogPromotion[];
    top_services: HeroService[];
    currency: string;
};

export type WelcomeProps = {
    top_services: HeroService[];
    currency: string;
};
