<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Hash;
use Mail;
use Session;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Sign-in, registration and profile settings for suppliers (artists) and admins.
 */
class CustomAuthController extends Controller
{

    public function index()
    {
        // Signed-in users never get here: the guest middleware sends them to their dashboard.
        return view('auth.login');
    }


    public function customLogin(Request $request)
    {
        $request->validate([
            'email' => ['required','string', 'email', 'max:255'],
            'password' => ['required','string', 'min:8'],
        ]);

        $credentials = $request->only('email', 'password');
        if (Auth::attempt($credentials)) {
          // New session id after login, so a session id planted before login is useless.
          $request->session()->regenerate();
          if(Auth::user()->status=='verified'){
            if(Auth::user()->role=='1'){
              return redirect()->route('admin');
            }
            else{
              // Only the email is kept; the password is never stored in the session.
              session(['email'=>Auth::user()->email]);
              Session::save();
              return redirect()->route('user')->withSuccess('Signed in');
            }
          }
          else{
            // An unverified account must not stay signed in.
            Auth::logout();
            return redirect()->back()->with('notverified', 'You didn\'t verify your Email.');
          }
        }
        else{
          return redirect()->back()->with('notvalid','Login details are not valid');
        }

    }

    public function registration()
    {
        return view('auth.login');
    }

    /**
     * Saves an uploaded profile photo under public/profiles and returns its file name.
     * The name is generated, never built from what the user typed.
     */
    private function storeProfilePhoto($file): string
    {
        $file_name = 'user_'.Str::random(16).'.'.$file->extension();
        $file->move(public_path('profiles'), $file_name);
        return $file_name;
    }

    public function customRegistration(Request $request)
    {
        $request->validate([
          'name' => ['required', 'string', 'max:255'],
          'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
          'password' => ['required', 'string', 'min:8', 'confirmed'],
          'phone' => ['required', 'string', 'min:8', 'max:20'],
          'countryCode' => ['required', 'regex:/^[0-9]{1,4}$/'],
          'address' => ['nullable', 'string', 'max:255'],
          'photoprofile' => ['nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $u = new User;
        $u->name = $request->name;
        $u->email = $request->email;
        $u->password = Hash::make($request->password);
        $u->phone = "+".$request->countryCode.$request->phone;
        $u->nbOfSales = '0';
        $u->reported='0';
        $u->address=$request->address;
        $u->verification_token=Str::random(40);
        $u->subscribers=json_encode([]);

        if($request->hasFile('photoprofile')){
          $u->photo = $this->storeProfilePhoto($request->file('photoprofile'));
        }
        $u->save();

        $data = [
          'recipient'=>$u->email,
          'to'=>$u->name,
          'token'=> $u->verification_token,
          'subject'=>'Verification Link'
        ];

        Mail::send('layouts.email-template', $data, function($message) use ($data) {
          $message->to($data['recipient'])
          ->subject($data['subject']);
        });

        return redirect()->route('register-user')->with('registered','Kindly check your an Email inbox with a link to verify your registered email.');
    }

    public function verify(Request $request)
    {
        $user = User::where('verification_token','=',$request->token)->first();
        if($user!=null){
          $user->status='verified';
          $user->save();
        }
        return redirect()->route('register-user')->with('verified','Your email is verified successfully.');
    }

    public function signOut(Request $request) {
        session()->pull('email');
        session()->pull('password'); // clears it from sessions created before this fix
        Auth::logout();
        $request->session()->regenerate();

        return Redirect('login');
    }


    public function updateUser(Request $request)
    {
        $request->validate([
          'name' => ['required', 'string', 'max:255'],
          'phone' => ['nullable', 'string', 'max:30'],
          'aboutme' => ['nullable', 'string', 'max:2000'],
          'address' => ['nullable', 'string', 'max:255'],
          'cardNumber' => ['nullable', 'string', 'max:30'],
        ]);

        // Suppliers can only edit their own profile.
        $u = Auth::user();
        $u->name=$request->name;
        $u->phone=$request->phone;
        $u->aboutme=$request->aboutme;
        $u->address=$request->address;
        $u->card_number=$request->cardNumber;

        if($request->hasFile('photo')){
          $request->validate(['photo' => ['image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120']]);
          $u->photo = $this->storeProfilePhoto($request->file('photo'));
        }
        $u->save();
        return response()->json([
          'success' =>'Successfully Updated'
        ]);
    }

    public function changePassword(Request $request)
    {
        $u = Auth::user();
        if(!Hash::check((string)$request->oldpassword, $u->password)){
          return response()->json([
            'success' =>'Old password is not correct.'
          ]);
        }
        if(strlen((string)$request->newpassword) < 8){
          return response()->json([
            'success' =>'The new password must be at least 8 characters.'
          ]);
        }
        $u->password=Hash::make($request->newpassword);
        $u->save();
        return response()->json([
          'success' =>'Password changed successfully!'
        ]);
    }
}
