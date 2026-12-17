import axios, { AxiosError, AxiosRequestConfig } from 'axios';
import type { ApiEnvelope } from '../types';

const apiBaseUrl = import.meta.env.VITE_API_BASE_URL || '/api';

const client = axios.create({
  baseURL: apiBaseUrl,
  timeout: 15000,
  withCredentials: true,
  withXSRFToken: true,
});

client.interceptors.response.use(
  (response) => response,
  (error: { response?: { status?: number } }) => {
    if (error.response?.status === 401) {
      if (window.location.pathname !== '/login')
        window.location.assign('/login');
    }
    return Promise.reject(error);
  }
);

let csrfPromise: Promise<void> | null = null;

const csrfEndpoint = (): string => {
  const url = new URL(apiBaseUrl, window.location.origin);
  url.pathname = `${url.pathname
    .replace(/\/api\/?$/, '')
    .replace(/\/$/, '')}/sanctum/csrf-cookie`;
  url.search = '';
  url.hash = '';
  return url.toString();
};

export const ensureCsrfCookie = async (): Promise<void> => {
  if (!csrfPromise) {
    csrfPromise = axios
      .get(csrfEndpoint(), {
        timeout: 15000,
        withCredentials: true,
        withXSRFToken: true,
      })
      .then(() => undefined)
      .catch((error) => {
        csrfPromise = null;
        throw error;
      });
  }
  return csrfPromise;
};

const needsCsrf = (method: string | undefined): boolean =>
  !['get', 'head', 'options'].includes((method || 'get').toLowerCase());

interface InternalRequestConfig extends AxiosRequestConfig {
  csrfRetried?: boolean;
}

async function execute<T>(config: InternalRequestConfig): Promise<T> {
  const { csrfRetried = false, ...axiosConfig } = config;
  const unsafe = needsCsrf(axiosConfig.method);
  if (unsafe) await ensureCsrfCookie();

  try {
    const response = await client.request<ApiEnvelope<T>>(axiosConfig);
    return response.data.data;
  } catch (error) {
    if (
      unsafe &&
      !csrfRetried &&
      error instanceof AxiosError &&
      error.response?.status === 419
    ) {
      csrfPromise = null;
      await ensureCsrfCookie();
      return execute<T>({ ...axiosConfig, csrfRetried: true });
    }
    throw error;
  }
}

export async function request<T>(config: AxiosRequestConfig): Promise<T> {
  return execute<T>(config);
}

export default client;
