const SLUG_PLACEHOLDER = '__STD_MODULE_SLUG__';

export type ApiConfig = {
  modulesUrl: string;
  moduleUrlTemplate: string;
};

const isHttpUrl = (value: string): boolean => {
  try {
    const url = new URL(value);
    return (
      (url.protocol === 'https:' || url.protocol === 'http:') &&
      !url.username &&
      !url.password &&
      !url.hash
    );
  } catch {
    return false;
  }
};

export const parseApiConfig = (value: unknown): ApiConfig => {
  if (typeof value !== 'object' || value === null) {
    throw new Error('Invalid API configuration');
  }
  const config = value as Record<string, unknown>;
  if (
    typeof config.modulesUrl !== 'string' ||
    typeof config.moduleUrlTemplate !== 'string' ||
    !isHttpUrl(config.modulesUrl) ||
    !isHttpUrl(config.moduleUrlTemplate) ||
    config.moduleUrlTemplate.split(SLUG_PLACEHOLDER).length !== 2
  ) {
    throw new Error('Invalid API configuration');
  }
  const template = new URL(config.moduleUrlTemplate);
  if (
    !template.pathname.includes(SLUG_PLACEHOLDER) &&
    !template.searchParams.get('rest_route')?.includes(SLUG_PLACEHOLDER)
  ) {
    throw new Error('Invalid API configuration');
  }
  return {
    modulesUrl: config.modulesUrl,
    moduleUrlTemplate: config.moduleUrlTemplate,
  };
};

const readRuntimeConfig = (): unknown => {
  const element = document.getElementById('std-api-config');
  if (!element?.textContent) {
    throw new Error('Missing API configuration');
  }
  return JSON.parse(element.textContent) as unknown;
};

export const readApiConfig = (): ApiConfig => parseApiConfig(readRuntimeConfig());

export const readQrConfirmUrl = (): string => {
  const config = readRuntimeConfig();
  if (
    typeof config !== 'object' ||
    config === null ||
    !('qrConfirmUrl' in config) ||
    typeof config.qrConfirmUrl !== 'string' ||
    !isHttpUrl(config.qrConfirmUrl)
  ) {
    throw new Error('Invalid QR configuration');
  }
  return config.qrConfirmUrl;
};

export const moduleDetailUrl = (config: ApiConfig, slug: string): string =>
  config.moduleUrlTemplate.replace(SLUG_PLACEHOLDER, encodeURIComponent(slug));
