Add-Type @'
using System;using System.Runtime.InteropServices;using System.Text;
public static class RendererNative {
 public delegate bool CB(IntPtr h,IntPtr p);
 [DllImport("user32.dll")]static extern bool EnumWindows(CB c,IntPtr p);
 [DllImport("user32.dll")]static extern bool EnumChildWindows(IntPtr h,CB c,IntPtr p);
 [DllImport("user32.dll")]static extern uint GetWindowThreadProcessId(IntPtr h,out uint p);
 [DllImport("user32.dll",CharSet=CharSet.Unicode)]static extern int GetClassName(IntPtr h,StringBuilder s,int n);
 [DllImport("oleacc.dll")]static extern int AccessibleObjectFromWindow(IntPtr h,uint id,ref Guid iid,[MarshalAs(UnmanagedType.IDispatch)]out object result);
 public static object Get(uint pid){object answer=null;EnumWindows((h,p)=>{uint id;GetWindowThreadProcessId(h,out id);if(id==pid)EnumChildWindows(h,(ch,cp)=>{var name=new StringBuilder(128);GetClassName(ch,name,128);if(name.ToString()=="_WwG"){Guid iid=new Guid("00020400-0000-0000-C000-000000000046");object obj;int hr=AccessibleObjectFromWindow(ch,0xFFFFFFF0,ref iid,out obj);if(hr==0)answer=obj;}return true;},IntPtr.Zero);return true;},IntPtr.Zero);return answer;}
}
'@
