// Local administrative CLI. Never put the admin token in the public web app.
const url=process.env.ANBAR_LICENSE_API;
const secret=process.env.ANBAR_LICENSE_ADMIN_TOKEN;
if(!url || !/^https:\/\//.test(url) || !secret){
  console.error('Set ANBAR_LICENSE_API (https://...) and ANBAR_LICENSE_ADMIN_TOKEN securely in your terminal environment.');process.exit(2);
}
const [op,id,arg]=process.argv.slice(2);
const plans=new Set(['gift','paid','revoked','trial']);
let path='/v1/admin/license',body={installationId:id,plan:op};
if(op==='list'){path='/v1/admin/list';body={offset:Number(id||0)};}
else {
 if(!plans.has(op)||!id){console.error('Usage: list [offset] | gift <installationId> | paid <installationId> 2027-12-31 | revoked <installationId> | trial <installationId>');process.exit(2);}
 if(op==='paid'){
  if(!/^\d{4}-\d{2}-\d{2}$/.test(arg||'')){console.error('Paid license requires YYYY-MM-DD expiry date');process.exit(2);}
  body.expiresAt=`${arg}T23:59:59.999Z`;
 }
}
const response=await fetch(`${url.replace(/\/$/,'')}${path}`,{
 method:'POST',headers:{Authorization:`Bearer ${secret}`,'Content-Type':'application/json'},
 body:JSON.stringify(body),cache:'no-store'});
const result=await response.json().catch(()=>({error:'invalid_response'}));
if(!response.ok){console.error('License API error',response.status,result.error);process.exit(1);}
console.log(JSON.stringify(result,null,2));
