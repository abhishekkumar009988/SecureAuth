const { TextEncoder, TextDecoder } = require('util');
Object.assign(global, { TextEncoder, TextDecoder });
window.matchMedia = () => ({
  matches: false,
  addEventListener() {},
  removeEventListener() {},
});
