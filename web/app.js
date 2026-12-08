import { initializeApp } from "https://www.gstatic.com/firebasejs/11.0.2/firebase-app.js";
import { getAuth, onAuthStateChanged, signInWithEmailAndPassword, createUserWithEmailAndPassword, sendEmailVerification, signOut, reload } from "https://www.gstatic.com/firebasejs/11.0.2/firebase-auth.js";
import { firebaseConfig } from "/firebase-config.js";
const auth=getAuth(initializeApp(firebaseConfig)), $=id=>document.getElementById(id);
let profile=null, studentToken=sessionStorage.getItem("studentToken")||""; const today=new Date(Date.now()-new Date().getTimezoneOffset()*60000).toISOString().slice(0,10); $("todayDate").textContent=today; $("markDate").value=today;
function note(id,msg,type=""){const e=$(id);e.textContent=msg;e.className="notice "+type;}
function global(msg,type=""){note("globalNotice",msg,type);$("globalNotice").classList.remove("hidden");}
function show(id){["authView","profileSetup","appView"].forEach(x=>$(x).classList.toggle("hidden",x!==id));}
function authMode(reg){$("loginForm").classList.toggle("hidden",reg);$("registerForm").classList.toggle("hidden",!reg);}
function esc(v){return String(v??"").replace(/[&<>"]/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]));}
async function api(path,opts={}){const u=auth.currentUser;if(!u&&!studentToken)throw Error("Please sign in again");const token=studentToken||(await u.getIdToken());const r=await fetch(path,{...opts,headers:{"Content-Type":"application/json","Authorization":"Bearer "+token,...opts.headers}});const d=await r.json();if(!r.ok||!d.ok)throw Error(d.error||"Request failed");return d;}
$("showRegister").onclick=()=>authMode(true);$("showLogin").onclick=()=>authMode(false);
$("showStudentLogin").onclick=()=>{$("loginForm").classList.add("hidden");$("registerForm").classList.add("hidden");$("studentLoginForm").classList.remove("hidden");$("showStudentLogin").classList.add("hidden");$("showEmailLogin").classList.remove("hidden");};
$("showEmailLogin").onclick=()=>{$("studentLoginForm").classList.add("hidden");$("loginForm").classList.remove("hidden");$("showEmailLogin").classList.add("hidden");$("showStudentLogin").classList.remove("hidden");};
$("studentLoginForm").onsubmit=async e=>{e.preventDefault();try{const r=await fetch("/api/student-login",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({student_id:$("studentLoginId").value.trim(),password:$("studentLoginPassword").value})});const d=await r.json();if(!r.ok||!d.ok)throw Error("Student ID or password is incorrect.");studentToken=d.token;sessionStorage.setItem("studentToken",studentToken);profile=d.profile;render();await loadAttendance();}catch(x){note("authNotice",x.message,"error");$("authNotice").classList.remove("hidden");}};
$("loginForm").onsubmit=async e=>{e.preventDefault();try{await signInWithEmailAndPassword(auth,$("email").value.trim(),$("password").value);}catch(x){note("authNotice",x.message,"error");$("authNotice").classList.remove("hidden");}};
$("registerForm").onsubmit=async e=>{e.preventDefault();try{const c=await createUserWithEmailAndPassword(auth,$("regEmail").value.trim(),$("regPassword").value);await sendEmailVerification(c.user);await signOut(auth);authMode(false);note("authNotice","Account created. Verify your email, then sign in to complete your profile.","success");$("authNotice").classList.remove("hidden");}catch(x){note("authNotice",x.message,"error");$("authNotice").classList.remove("hidden");}};
$("logout").onclick=async()=>{studentToken="";sessionStorage.removeItem("studentToken");profile=null;await signOut(auth);};
onAuthStateChanged(auth,async u=>{profile=null;if(studentToken){try{const me=await api("/api/me");profile=me.profile;render();await loadAttendance();return;}catch{studentToken="";sessionStorage.removeItem("studentToken");}}if(!u){$("topUser").textContent="";show("authView");return;} $("topUser").textContent=u.email||"";try{await reload(u);if(!u.emailVerified){show("authView");note("authNotice","Verify your email, then sign in again.","error");$("authNotice").classList.remove("hidden");return;}let me;try{me=await api("/api/me");}catch(x){if(x.message==="PROFILE_NOT_FOUND"){show("profileSetup");return;}throw x;}profile=me.profile;render();await loadAttendance();}catch(x){show("authView");note("authNotice",x.message,"error");$("authNotice").classList.remove("hidden");}});
$("profileForm").onsubmit=async e=>{e.preventDefault();try{await api("/api/register",{method:"POST",body:JSON.stringify({student_id:$("profileId").value.trim(),first_name:$("profileFirst").value.trim(),last_name:$("profileLast").value.trim()})});const me=await api("/api/me");profile=me.profile;render();await loadAttendance();}catch(x){global(x.message,"error");}};
function render(){show("appView");if(profile.role==="admin")$("adminQrPanel").classList.remove("hidden");$("welcome").textContent="Hello, "+profile.first_name;$("identity").textContent=profile.student_id+" · "+profile.email;$("role").textContent=profile.role;$("studentsTab").classList.toggle("hidden",profile.role!=="admin");$("overviewNotice").textContent=profile.role==="admin"?"Administrator access enabled.":"Your attendance records are shown below.";}
async function loadAttendance(){const d=await api("/api/attendance");const a=d.attendance||[];$("todayStatus").textContent=(a.find(x=>x.attendance_date===today)||{}).status||"No record";$("attendanceRows").innerHTML=a.length?a.map(x=>"<tr><td>"+esc(x.attendance_date)+"</td><td>"+esc(x.student_id)+" · "+esc(x.first_name)+" "+esc(x.last_name)+"</td><td>"+esc(x.status)+"</td><td>"+esc(x.source)+"</td></tr>").join(""):'<tr><td colspan="4">No attendance records.</td></tr>';if(profile.role==="admin")await loadStudents();}
async function loadStudents(){const d=await api("/api/students");$("studentRows").innerHTML=(d.students||[]).map(s=>"<tr><td>"+esc(s.student_id)+"</td><td>"+esc(s.first_name)+" "+esc(s.last_name)+"</td><td>"+esc(s.email)+"</td><td>"+(s.active?"Active":"Inactive")+"</td></tr>").join("");}
$("studentForm").onsubmit=async e=>{e.preventDefault();try{await api("/api/students",{method:"POST",body:JSON.stringify({student_id:$("newStudentId").value,first_name:$("newStudentFirst").value,last_name:$("newStudentLast").value,email:$("newStudentEmail").value,password:$("newStudentPassword").value})});e.target.reset();await loadStudents();global("Student added. Give the student their ID and initial password.","success");}catch(x){global(x.message,"error");}};
$("resetStudentPasswordForm").onsubmit=async e=>{e.preventDefault();try{await api("/api/student-password",{method:"POST",body:JSON.stringify({student_id:$("resetStudentId").value.trim(),password:$("resetStudentPassword").value})});e.target.reset();global("Student password updated. Previous student sessions have been signed out.","success");}catch(x){global(x.message,"error");}};
$("markForm").onsubmit=async e=>{e.preventDefault();try{await api("/api/attendance",{method:"POST",body:JSON.stringify({student_id:$("markStudentId").value,date:$("markDate").value,status:$("markStatus").value})});await loadAttendance();global("Attendance saved.","success");}catch(x){global(x.message,"error");}};
document.querySelectorAll("[data-tab]").forEach(b=>b.onclick=()=>{document.querySelectorAll("[data-tab]").forEach(x=>x.classList.toggle("active",x===b));["overview","attendance","students"].forEach(t=>$(t==="students"?"studentsTabPanel":t+"Tab").classList.toggle("hidden",t!==b.dataset.tab));});

let qrStream=null, qrScanActive=false;
function scanNote(message,type=""){note("scanNotice",message,type);$("scanNotice").classList.remove("hidden");}
function stopQrCamera(){qrScanActive=false;if(qrStream){qrStream.getTracks().forEach(t=>t.stop());qrStream=null;}$("qrVideo").classList.add("hidden");$("stopScan").classList.add("hidden");}
$("startScan").onclick=async()=>{
  try{
    if(!("BarcodeDetector" in window))throw Error("This browser does not support QR scanning. Please use Chrome on Android or enter a QR scan from a supported device.");
    const detector=new BarcodeDetector({formats:["qr_code"]});
    qrStream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:"environment"}},audio:false});
    $("qrVideo").srcObject=qrStream;$("qrVideo").classList.remove("hidden");$("stopScan").classList.remove("hidden");await $("qrVideo").play();qrScanActive=true;
    const scan=async()=>{if(!qrScanActive)return;try{const codes=await detector.detect($("qrVideo"));if(codes.length){const raw=codes[0].rawValue;let token=raw;try{const parsed=new URL(raw);token=parsed.searchParams.get("token")||raw;}catch{}if(!/^[a-f0-9]{64}$/.test(token))throw Error("QR code is not valid for Smart Attendance");stopQrCamera();const result=await api("/api/attendance/qr",{method:"POST",body:JSON.stringify({token})});scanNote(result.message+" · "+result.date,result.recorded?"success":"");await loadAttendance();return;}}catch(e){if(e.message!=="QR_EXPIRED_OR_INVALID")scanNote(e.message,"error");}if(qrScanActive)requestAnimationFrame(scan);};
    scan();
  }catch(e){stopQrCamera();scanNote(e.message||"Could not open camera","error");}
};
$("stopScan").onclick=stopQrCamera;
if(profile?.role==="admin")$("adminQrPanel").classList.remove("hidden");
$("createQr").onclick=async()=>{
  try{
    const date=$("qrDate").value||today;
    const d=await api("/api/qr-sessions",{method:"POST",body:JSON.stringify({date})});
    $("qrCode").innerHTML="";
    if(!window.QRCode)throw Error("QR generator did not load. Refresh the page and try again.");
    new QRCode($("qrCode"),{text:d.session.token,width:240,height:240,correctLevel:QRCode.CorrectLevel.M});
    note("qrExpiry","This QR expires in 10 minutes. Date: "+d.session.date,"success");$("qrExpiry").classList.remove("hidden");
  }catch(e){global(e.message,"error");}
};
