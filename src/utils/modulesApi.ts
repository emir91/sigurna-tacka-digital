import type { Module, ModuleListResponse } from '../types/module';
import { moduleDetailUrl, readApiConfig } from './apiConfig';

export class ModuleApiError extends Error {
  readonly kind: 'not-found' | 'request' | 'invalid';

  constructor(kind: 'not-found' | 'request' | 'invalid') {
    super(`Module API: ${kind}`);
    this.kind = kind;
  }
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
  typeof value === 'object' && value !== null && !Array.isArray(value);

type ModuleResponse = Omit<Module, 'moduleType'> & {
  moduleType?: Module['moduleType'];
};

type ModuleListApiResponse = { items: ModuleResponse[]; total: number };

const isHttpUrl = (value: string): boolean => {
  try {
    const url = new URL(value);
    return (url.protocol === 'https:' || url.protocol === 'http:') && !url.username && !url.password;
  } catch {
    return false;
  }
};

export const isModule = (value: unknown): value is ModuleResponse =>
  isRecord(value) &&
  typeof value.id === 'number' &&
  Number.isSafeInteger(value.id) &&
  value.id > 0 &&
  typeof value.slug === 'string' &&
  value.slug.length > 0 &&
  typeof value.title === 'string' &&
  typeof value.description === 'string' &&
  (!('moduleType' in value) || value.moduleType === 'educational' || value.moduleType === 'support') &&
  typeof value.videoUrl === 'string' &&
  (value.videoSource === 'youtube' || value.videoSource === 'media' || value.videoSource === 'none') &&
  typeof value.videoMimeType === 'string' &&
  (value.videoSource === 'media'
    ? (value.videoUrl === '' && value.videoMimeType === '') ||
      (['video/mp4', 'video/webm', 'video/ogg'].includes(value.videoMimeType) && isHttpUrl(value.videoUrl))
    : value.videoMimeType === '' && (value.videoSource !== 'none' || value.videoUrl === '')) &&
  (!('workbook' in value) ||
    value.workbook === null ||
    (isRecord(value.workbook) &&
      typeof value.workbook.url === 'string' &&
      isHttpUrl(value.workbook.url) &&
      typeof value.workbook.filename === 'string' &&
      value.workbook.filename.length > 0)) &&
  typeof value.iconKey === 'string' &&
  typeof value.order === 'number' &&
  Number.isSafeInteger(value.order) &&
  value.order > 0;

const isModuleList = (value: unknown): value is ModuleListApiResponse =>
  isRecord(value) &&
  Array.isArray(value.items) &&
  value.items.every(isModule) &&
  typeof value.total === 'number' &&
  Number.isSafeInteger(value.total) &&
  value.total === value.items.length;

const normalizeModule = (module: ModuleResponse): Module => ({
  ...module,
  moduleType: module.moduleType ?? 'educational',
});

const request = async (
  url: string,
  signal: AbortSignal,
  detail = false,
): Promise<unknown> => {
  const response = await fetch(url, {
    method: 'GET',
    credentials: 'omit',
    cache: 'no-store',
    signal,
    headers: { Accept: 'application/json' },
  });
  if (response.status === 404 && detail) {
    try {
      const error: unknown = await response.json();
      if (isRecord(error) && error.code === 'std_module_not_found') {
        throw new ModuleApiError('not-found');
      }
    } catch (error) {
      if (signal.aborted || error instanceof ModuleApiError) throw error;
    }
  }
  if (!response.ok) {
    throw new ModuleApiError('request');
  }
  try {
    return (await response.json()) as unknown;
  } catch (error) {
    if (signal.aborted) throw error;
    throw new ModuleApiError('invalid');
  }
};

export const getModules = async (
  signal: AbortSignal,
): Promise<ModuleListResponse> => {
  if (import.meta.env.DEV && import.meta.env.VITE_USE_MOCK_DATA === 'true') {
    const { modules } = await import('../data/modules');
    signal.throwIfAborted();
    return { items: modules, total: modules.length };
  }
  const data = await request(readApiConfig().modulesUrl, signal);
  if (!isModuleList(data)) throw new ModuleApiError('invalid');
  return { items: data.items.map(normalizeModule), total: data.total };
};

export const getModuleBySlug = async (
  slug: string,
  signal: AbortSignal,
): Promise<Module> => {
  if (import.meta.env.DEV && import.meta.env.VITE_USE_MOCK_DATA === 'true') {
    const { modules } = await import('../data/modules');
    signal.throwIfAborted();
    const module = modules.find((item) => item.slug === slug);
    if (!module) throw new ModuleApiError('not-found');
    return module;
  }
  const data = await request(
    moduleDetailUrl(readApiConfig(), slug),
    signal,
    true,
  );
  if (!isModule(data)) throw new ModuleApiError('invalid');
  return normalizeModule(data);
};
