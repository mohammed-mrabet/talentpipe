import { All, Controller, Req, Res } from '@nestjs/common';
import { Throttle } from '@nestjs/throttler';
import type { Response } from 'express';
import { AuthenticatedRequest, Public } from '../auth/guards';
import { RequestWithId } from '../common/request-id.middleware';
import { ProxyService } from './proxy.service';

/**
 * Two entry points to the core API:
 *  - /api/public/**  careers site (job board, applications): no token, strict rate limit;
 *  - /api/**         back-office: valid access token required (global JwtAuthGuard).
 * Business authorization (who may see which application) is enforced again by
 * the core API, which verifies the same token: the gateway is not the only lock.
 */
@Controller()
export class ProxyController {
  constructor(private readonly proxy: ProxyService) {}

  @Public()
  @Throttle({ default: { limit: 30, ttl: 60_000 } })
  @All('api/public/*path')
  forwardPublic(@Req() req: RequestWithId, @Res() res: Response): Promise<void> {
    return this.proxy.forward(req, res, req.id);
  }

  /** Service-to-service endpoints of the core API are only reachable inside the network. */
  @Public()
  @All('api/internal/*path')
  internalNotExposed(@Res() res: Response): void {
    res.status(404).json({ statusCode: 404, message: 'Not Found' });
  }

  @All('api/*path')
  forwardPrivate(@Req() req: AuthenticatedRequest & RequestWithId, @Res() res: Response): Promise<void> {
    return this.proxy.forward(req, res, req.id);
  }
}
