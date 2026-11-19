import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Bot,
    Clock3,
    MessageCircle,
    Search,
    Sparkles,
    Tag,
    Wrench,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { ChatWidget } from '@/components/chat/chat-widget';
import type { ChatPrefill } from '@/components/chat/chat-widget';
import { ServiceHeroCarousel } from '@/components/service-hero-carousel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Separator } from '@/components/ui/separator';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { formatMoney } from '@/lib/format-money';
import { chat, dashboard, home, login } from '@/routes';
import type {
    CatalogPromotion,
    CatalogService,
    ServiceCatalogProps,
} from '@/types';

function promotionLabel(promotion: CatalogPromotion, currency: string): string {
    if (promotion.discount_type === 'percent') {
        return `${Number(promotion.discount_value).toFixed(0)}% de descuento`;
    }

    return `${formatMoney(promotion.discount_value, currency)} de descuento`;
}

function DetailSection({
    title,
    body,
}: {
    title: string;
    body: string | null;
}) {
    if (body === null || body.trim() === '') {
        return null;
    }

    return (
        <div className="space-y-1">
            <h3 className="text-sm font-semibold">{title}</h3>
            <p className="text-sm whitespace-pre-line text-muted-foreground">
                {body}
            </p>
        </div>
    );
}

export default function ServicesIndex({
    categories,
    services,
    combos,
    promotions,
    top_services,
    currency,
}: ServiceCatalogProps) {
    const { auth } = usePage().props;
    const [query, setQuery] = useState('');
    const [categoryId, setCategoryId] = useState<number | null>(null);
    const [detailService, setDetailService] = useState<CatalogService | null>(
        null,
    );
    const [chatOpen, setChatOpen] = useState(false);
    const [chatPrefill, setChatPrefill] = useState<ChatPrefill | null>(null);

    const filteredServices = useMemo(() => {
        const needle = query.trim().toLocaleLowerCase('es');

        return services.filter((service) => {
            if (categoryId !== null && service.category_id !== categoryId) {
                return false;
            }

            if (needle === '') {
                return true;
            }

            const haystack = [
                service.name,
                service.description ?? '',
                service.category ?? '',
                ...service.modalities.map((modality) => modality.name),
            ]
                .join(' ')
                .toLocaleLowerCase('es');

            return haystack.includes(needle);
        });
    }, [services, query, categoryId]);

    const openChat = (service: CatalogService | null) => {
        setChatPrefill(
            service === null
                ? null
                : {
                      categoryId: service.category_id,
                      serviceId: service.id,
                  },
        );
        setChatOpen(true);
    };

    return (
        <>
            <Head title="Servicios y precios" />
            <div className="min-h-svh bg-background text-foreground">
                <header className="sticky top-0 z-30 border-b bg-background/95 backdrop-blur">
                    <div className="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-4 py-3">
                        <Link
                            href={home()}
                            className="flex items-center gap-2 font-semibold"
                        >
                            <Wrench className="size-5 text-primary" />
                            Soporte Técnico
                        </Link>
                        <nav className="flex items-center gap-1">
                            <Button asChild variant="ghost" size="sm">
                                <Link href={chat()}>Asistente</Link>
                            </Button>
                            {auth.user ? (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={dashboard()}>Mi cuenta</Link>
                                </Button>
                            ) : (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={login()}>Iniciar sesión</Link>
                                </Button>
                            )}
                        </nav>
                    </div>
                </header>

                <main className="mx-auto w-full max-w-6xl space-y-14 px-4 py-10 pb-28">
                    <ServiceHeroCarousel
                        services={top_services}
                        currency={currency}
                    />

                    <section className="space-y-6">
                        <div className="space-y-3">
                            <Badge variant="secondary">
                                <Sparkles className="size-3" />
                                Catálogo de servicios
                            </Badge>
                            <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">
                                Encuentra el servicio que necesitas
                            </h1>
                            <p className="max-w-3xl text-sm text-muted-foreground sm:text-base">
                                Explora descripciones, precios de referencia,
                                combos y promociones vigentes. El importe final
                                se calcula en el backend al cotizar, según la
                                modalidad y los descuentos aplicables.
                            </p>
                        </div>

                        <div className="flex flex-col gap-3 sm:flex-row">
                            <div className="relative w-full sm:max-w-xl">
                                <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    aria-label="Buscar servicios"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="Buscar por servicio, categoría o palabra clave"
                                    className="pl-9"
                                />
                            </div>
                            <Button
                                type="button"
                                onClick={() => openChat(null)}
                                className="shrink-0"
                            >
                                <Bot />
                                Abrir asistente
                            </Button>
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    categoryId === null ? 'default' : 'outline'
                                }
                                onClick={() => setCategoryId(null)}
                            >
                                Todos
                            </Button>
                            {categories.map((category) => (
                                <Button
                                    key={category.id}
                                    type="button"
                                    size="sm"
                                    variant={
                                        categoryId === category.id
                                            ? 'default'
                                            : 'outline'
                                    }
                                    onClick={() => setCategoryId(category.id)}
                                >
                                    {category.name}
                                </Button>
                            ))}
                        </div>
                    </section>

                    <section className="space-y-5">
                        <div>
                            <h2 className="text-2xl font-semibold tracking-tight">
                                Servicios
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {filteredServices.length}{' '}
                                {filteredServices.length === 1
                                    ? 'servicio encontrado'
                                    : 'servicios encontrados'}
                            </p>
                        </div>

                        {filteredServices.length === 0 ? (
                            <Card className="border-dashed">
                                <CardContent className="py-12 text-center text-sm text-muted-foreground">
                                    No encontramos servicios con esos filtros.
                                    Prueba otra palabra o categoría.
                                </CardContent>
                            </Card>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {filteredServices.map((service) => (
                                    <Card
                                        key={service.id}
                                        className="flex h-full flex-col"
                                    >
                                        <CardHeader className="gap-2">
                                            <div className="flex items-start justify-between gap-2">
                                                <Badge variant="secondary">
                                                    {service.category ??
                                                        'Servicio'}
                                                </Badge>
                                                {service.estimated_duration_minutes !==
                                                    null && (
                                                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                                        <Clock3 className="size-3.5" />
                                                        {
                                                            service.estimated_duration_minutes
                                                        }{' '}
                                                        min
                                                    </span>
                                                )}
                                            </div>
                                            <CardTitle className="text-lg">
                                                {service.name}
                                            </CardTitle>
                                            <CardDescription className="line-clamp-2">
                                                {service.description ??
                                                    'Sin descripción disponible.'}
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent className="flex flex-1 flex-col gap-4">
                                            <div className="flex flex-wrap gap-1">
                                                {service.modalities.map(
                                                    (modality) => (
                                                        <Badge
                                                            key={modality.id}
                                                            variant="outline"
                                                        >
                                                            {modality.name}
                                                        </Badge>
                                                    ),
                                                )}
                                            </div>
                                            <div className="mt-auto space-y-3">
                                                <div>
                                                    <p className="text-xs text-muted-foreground">
                                                        Precio base
                                                    </p>
                                                    <p className="text-2xl font-semibold">
                                                        {formatMoney(
                                                            service.current_price,
                                                            service.currency ??
                                                                currency,
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        Desde · el total se
                                                        cotiza según modalidad y
                                                        promociones
                                                    </p>
                                                </div>
                                                <div className="flex gap-2">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        className="flex-1"
                                                        onClick={() =>
                                                            setDetailService(
                                                                service,
                                                            )
                                                        }
                                                    >
                                                        Ver detalle
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        className="flex-1"
                                                        onClick={() =>
                                                            openChat(service)
                                                        }
                                                    >
                                                        Cotizar
                                                        <Bot />
                                                    </Button>
                                                </div>
                                            </div>
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="space-y-5">
                        <div>
                            <h2 className="text-2xl font-semibold tracking-tight">
                                Combos promocionales
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Servicios agrupados a un precio especial.
                            </p>
                        </div>

                        {combos.length === 0 ? (
                            <Card className="border-dashed">
                                <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                    No hay combos disponibles en este momento.
                                </CardContent>
                            </Card>
                        ) : (
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {combos.map((combo) => (
                                    <Card key={combo.id} className="h-full">
                                        <CardHeader className="gap-2">
                                            <Badge>Combo</Badge>
                                            <CardTitle className="text-lg">
                                                {combo.name}
                                            </CardTitle>
                                            <CardDescription>
                                                {combo.description ??
                                                    'Paquete de servicios con precio especial.'}
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent className="space-y-4">
                                            <ul className="space-y-1 text-sm text-muted-foreground">
                                                {combo.items.map((item) => (
                                                    <li
                                                        key={`${combo.id}-${item.service_id}`}
                                                    >
                                                        {item.quantity}×{' '}
                                                        {item.service ??
                                                            `Servicio ${item.service_id}`}
                                                    </li>
                                                ))}
                                            </ul>
                                            <Separator />
                                            <div className="flex items-baseline gap-2">
                                                <span className="text-sm text-muted-foreground line-through">
                                                    {formatMoney(
                                                        combo.individual_price,
                                                        currency,
                                                    )}
                                                </span>
                                                <span className="text-xl font-semibold">
                                                    {formatMoney(
                                                        combo.promotional_price,
                                                        currency,
                                                    )}
                                                </span>
                                            </div>
                                            <Badge variant="secondary">
                                                Ahorras{' '}
                                                {formatMoney(
                                                    combo.discount_amount,
                                                    currency,
                                                )}
                                            </Badge>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="w-full"
                                                onClick={() => openChat(null)}
                                            >
                                                Consultar con asistente
                                                <ArrowRight />
                                            </Button>
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </section>

                    <section className="space-y-5">
                        <div>
                            <h2 className="text-2xl font-semibold tracking-tight">
                                Promociones vigentes
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Descuentos que se aplican al cotizar.
                            </p>
                        </div>

                        {promotions.length === 0 ? (
                            <Card className="border-dashed">
                                <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                    No hay promociones vigentes en este momento.
                                </CardContent>
                            </Card>
                        ) : (
                            <div className="grid gap-3 sm:grid-cols-2">
                                {promotions.map((promotion) => (
                                    <Card key={promotion.id}>
                                        <CardHeader className="flex-row items-start justify-between gap-3 space-y-0">
                                            <div className="space-y-1">
                                                <CardTitle className="text-base">
                                                    {promotion.name}
                                                </CardTitle>
                                                <CardDescription>
                                                    {promotion.description ??
                                                        ''}
                                                </CardDescription>
                                            </div>
                                            <Badge className="shrink-0">
                                                <Tag className="size-3" />
                                                {promotionLabel(
                                                    promotion,
                                                    currency,
                                                )}
                                            </Badge>
                                        </CardHeader>
                                        <CardContent className="text-xs text-muted-foreground">
                                            {promotion.category !== null
                                                ? `Aplica a la categoría ${promotion.category}`
                                                : promotion.services.length > 0
                                                  ? `Aplica a: ${promotion.services.map((service) => service.name).join(', ')}`
                                                  : 'Aplica a todos los servicios'}
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </section>
                </main>

                <Button
                    type="button"
                    className="fixed right-6 bottom-6 shadow-lg"
                    onClick={() => openChat(null)}
                >
                    <MessageCircle />
                    Asistente
                </Button>

                <Dialog
                    open={detailService !== null}
                    onOpenChange={(open) => {
                        if (!open) {
                            setDetailService(null);
                        }
                    }}
                >
                    <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                        <DialogHeader>
                            <DialogTitle>
                                {detailService?.name ?? ''}
                            </DialogTitle>
                            <DialogDescription>
                                {detailService?.category ?? 'Servicio'}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-4">
                            <DetailSection
                                title="Descripción"
                                body={detailService?.description ?? null}
                            />
                            <DetailSection
                                title="Problemas que resuelve"
                                body={detailService?.problems_solved ?? null}
                            />
                            <DetailSection
                                title="Trabajo incluido"
                                body={detailService?.included_work ?? null}
                            />
                            <DetailSection
                                title="Trabajo no incluido"
                                body={detailService?.excluded_work ?? null}
                            />
                            <DetailSection
                                title="Requisitos"
                                body={detailService?.requirements ?? null}
                            />
                            <div className="rounded-lg bg-muted p-3 text-sm">
                                <span className="text-muted-foreground">
                                    Precio base:{' '}
                                </span>
                                <span className="font-semibold">
                                    {formatMoney(
                                        detailService?.current_price ?? null,
                                        detailService?.currency ?? currency,
                                    )}
                                </span>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    El total final se calcula al cotizar según
                                    modalidad, domicilio y promociones.
                                </p>
                            </div>
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setDetailService(null)}
                            >
                                Cerrar
                            </Button>
                            <Button
                                type="button"
                                onClick={() => {
                                    if (detailService !== null) {
                                        setDetailService(null);
                                        openChat(detailService);
                                    }
                                }}
                            >
                                <Bot />
                                Cotizar con asistente
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                <Sheet open={chatOpen} onOpenChange={setChatOpen}>
                    <SheetContent
                        side="right"
                        className="w-full gap-0 p-0 sm:max-w-lg"
                    >
                        <SheetHeader className="sr-only">
                            <SheetTitle>Asistente de soporte</SheetTitle>
                            <SheetDescription>
                                Cotiza y registra una solicitud de soporte.
                            </SheetDescription>
                        </SheetHeader>
                        <ChatWidget embedded prefill={chatPrefill} />
                    </SheetContent>
                </Sheet>
            </div>
        </>
    );
}
