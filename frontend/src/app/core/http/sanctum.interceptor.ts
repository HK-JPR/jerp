import { HttpInterceptorFn } from '@angular/common/http';

const BACKEND_PATH_PATTERN = /^\/(?:api|sanctum)(?:\/|\?|$)/;

export const sanctumInterceptor: HttpInterceptorFn = (req, next) => {
  if (!BACKEND_PATH_PATTERN.test(req.url)) {
    return next(req);
  }

  const nextReq = req.clone({
    withCredentials: true,
    ...(req.headers.has('Accept') ? {} : { setHeaders: { Accept: 'application/json' } }),
  });

  return next(nextReq);
};
