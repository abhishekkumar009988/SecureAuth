// Swagger is a separate build entry so it never loads on the sign-in screen.
import SwaggerUI from 'swagger-ui-dist/swagger-ui-bundle.js';
import 'swagger-ui-dist/swagger-ui.css';
import spec from '../../docs/openapi.json';
SwaggerUI({
  dom_id: '#swagger',
  spec,
  validatorUrl: null,
  persistAuthorization: false,
  requestInterceptor: (r: { headers: Record<string, string> }) => {
    r.headers['X-SecureAuth'] = '1';
    return r;
  },
});
