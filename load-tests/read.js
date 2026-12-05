import http from 'k6/http';
import {check,sleep} from 'k6';
const base=__ENV.BASE_URL||'http://127.0.0.1:5173';
if (!/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/.test(base)) throw Error('This workload uses a local test service.');
if (!__ENV.TEST_JWT) throw Error('A signed token from a synthetic test account is required.');
export const options={vus:Number(__ENV.VUS||10),duration:__ENV.DURATION||'10s',summaryTrendStats:['avg','p(95)','p(99)'],thresholds:{http_req_failed:['rate<0.01'],http_req_duration:['p(95)<300']}};
export default function(){
    for(const path of ['/user','/sessions','/activity']){
        const response=http.get(base+'/api/v1'+path,{headers:{Authorization:'Bearer '+__ENV.TEST_JWT,Accept:'application/json'},tags:{endpoint:path}});
        check(response,{'authenticated response':r=>r.status===200});
    }
    sleep(1);
}
