import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useThemeTemplate } from '@/hooks/use-theme-template';
import { cn } from '@/lib/utils';

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginatedResult<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

interface TablePaginationProps<T> {
    paginated: PaginatedResult<T>;
    itemLabel?: string;
    perPage: string;
    onPerPageChange: (value: string) => void;
    perPageOptions?: Array<number | 'all'>;
}

export function TablePagination<T>({
    paginated,
    itemLabel = 'items',
    perPage,
    onPerPageChange,
    perPageOptions = [10, 25, 50, 100],
}: TablePaginationProps<T>) {
    const theme = useThemeTemplate();

    if (paginated.total === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-4 py-3 dark:border-neutral-800">
            <div className="flex flex-wrap items-center gap-4">
                <span className="text-xs text-gray-500 dark:text-neutral-400">
                    Showing <span className="font-medium text-gray-700 dark:text-neutral-200">{paginated.from ?? 0}</span> to{' '}
                    <span className="font-medium text-gray-700 dark:text-neutral-200">{paginated.to ?? 0}</span> of{' '}
                    <span className="font-medium text-gray-700 dark:text-neutral-200">{paginated.total}</span> {itemLabel}
                </span>

                <div className="flex items-center gap-2">
                    <span className="text-xs text-gray-500 dark:text-neutral-400">Rows:</span>
                    <Select value={perPage} onValueChange={onPerPageChange}>
                        <SelectTrigger
                            size="sm"
                            className="h-8 w-24 border-gray-200 bg-white px-2.5 py-1 text-xs font-medium text-gray-700 dark:border-neutral-800 dark:bg-neutral-900 dark:text-neutral-200"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent className="w-auto min-w-[110px]">
                            {perPageOptions.map((option) => (
                                <SelectItem
                                    key={option}
                                    value={String(option)}
                                    className="py-1.5 pr-8 pl-2.5 text-xs whitespace-nowrap"
                                >
                                    {option === 'all' ? 'All' : option}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-1">
                {paginated.links.map((link, i) => (
                    <Button
                        key={i}
                        type="button"
                        variant={link.active ? 'default' : 'ghost'}
                        size="sm"
                        disabled={!link.url}
                        className={cn(
                            'h-7 min-w-8 cursor-pointer px-2 text-xs',
                            link.active ? theme.primaryButton : 'text-gray-600 dark:text-neutral-300'
                        )}
                        onClick={() =>
                            link.url &&
                            router.get(link.url, {}, { preserveState: true, preserveScroll: true })
                        }
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ))}
            </div>
        </div>
    );
}
