import { readQrConfirmUrl } from './apiConfig';

const TOKEN_PARAMETER = 'std_qr_token';

export const captureQrToken = (
  location: Pick<Location, 'search' | 'pathname' | 'hash'>,
  history: Pick<History, 'state' | 'replaceState'>,
): string | null => {
  const params = new URLSearchParams(location.search);
  if (!params.has(TOKEN_PARAMETER)) return null;

  const token = params.get(TOKEN_PARAMETER);
  const remaining = location.search
    .slice(1)
    .split('&')
    .filter((part) => !new URLSearchParams(`_=&${part}`).has(TOKEN_PARAMETER))
    .join('&');
  const url = `${location.pathname}${remaining ? `?${remaining}` : ''}${location.hash}`;
  try {
    history.replaceState(history.state, '', url);
  } catch {
    console.warn('Could not remove the QR parameter from the URL.');
    return null;
  }
  return token;
};

type ConfirmationResult = 'success' | 'retry' | 'failure';

const confirm = async (url: string, token: string): Promise<ConfirmationResult> => {
  let response: Response;
  try {
    response = await fetch(url, {
      method: 'POST',
      credentials: 'omit',
      cache: 'no-store',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ token }),
    });
  } catch {
    return 'retry';
  }
  if (response.status >= 500 && response.status <= 599) return 'retry';
  if (!response.ok) return 'failure';
  try {
    const data: unknown = await response.json();
    return typeof data === 'object' && data !== null &&
      'success' in data && data.success === true
      ? 'success'
      : 'failure';
  } catch (error) {
    return error instanceof TypeError ? 'retry' : 'failure';
  }
};

export const createQrConfirmation = (token: string | null): (() => Promise<void>) => {
  let started = false;
  return async () => {
    if (started || !token) return;
    started = true;
    if (!/^[a-f0-9]{64}$/.test(token)) return;

    let url: string;
    try {
      url = readQrConfirmUrl();
    } catch {
      console.warn('QR confirmation is unavailable.');
      return;
    }

    let result = await confirm(url, token);
    if (result === 'retry') result = await confirm(url, token);
    if (result !== 'success') console.warn('QR confirmation failed.');
  };
};
