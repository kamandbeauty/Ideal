/** Read all server pages; a fixed response limit must not silently hide records. */
export async function fetchPaged<T>(makeQuery:()=>any,pageSize=500):Promise<T[]>{
 const rows:T[]=[];
 for(let offset=0;;offset+=pageSize){
  const query=makeQuery();
  const response=await (typeof query.range==='function'?query.range(offset,offset+pageSize-1):query);
  if(response.error)throw response.error;
  const page=(response.data||[]) as T[];rows.push(...page);
  if(typeof query.range!=='function'||page.length<pageSize)return rows;
 }
}
