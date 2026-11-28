<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Arr;
use Hash;
use Session;
use Mail;
use DB;

use App\Models\Client;
use App\Models\User;
use App\Models\Product;
use App\Models\Rate;
use App\Models\Order;
use App\Models\Message;
use App\Models\Cart;
use App\Models\Favorite;
use App\Models\Comment;
use App\Models\Productrate;
use App\Services\CartCheckout;
use Illuminate\Http\Request;

class ClientController extends Controller
{
  public function signup(Request $request)
  {
    $token = Str::random(40);

        $c = new Client;
        $c->name = $request->name;
        $c->email=$request->email;
        $c->password= Hash::make($request->password);
        $c->phone= $request->phone;
        $c->address= $request->address;
        $c->verification_token= $token;
        $c->save();

      $data = [
        'recipient'=>$request->email,
        'to'=>$request->name,
        'token'=> $c->verification_token,
        'subject'=>'Verification Link'
      ];

      Mail::send('layouts.email-template-client', $data, function($message) use ($data) {
        $message->to($data['recipient'])
        ->subject($data['subject']);
      });

      session(['clientemail'=>$request->email]);
      Session::save();

      session()->put('items', [    ['id' => '0', 'quantity' => 0, 'price' => 0],  ]);
      $items = session('items');
      foreach($items as $key => $item) {
          if ($item['id'] === '0') {
              $index = $key;
              break;
          }
      }

      session()->forget('items.'.$index);
      Session::save();

      return redirect()->back()->with('clientregistered','Kindly check your an Email inbox with a link to verify your registered email.');
  }

  public function verifyClient(Request $request)
  {
      $c = Client::where('verification_token','=',$request->token)->first();
      if($c!=null){
        $c->status='verified';
        $c->save();
      }
      return view('layouts.verifyEmail')->with('verified','Your email is verified.');
  }

  public function customClientLogin(Request $request)
  {
          $c = Client::where('email', '=', $request->email)->first();

          if($c != null) {
              if(Hash::check((string)$request->password, $c->password)){
                session()->pull('clientemail');
                // New session id after login, so a session id planted before login is useless.
                $request->session()->regenerate();

                session(['clientemail'=>$c->email]);
                Session::save();
                session()->put('items', [    ['id' => '0', 'quantity' => 0, 'price' => 0],  ]);
                $items = session('items');
                foreach($items as $key => $item) {
                    if ($item['id'] === '0') {
                        $index = $key;
                        break;
                    }
                }

                session()->forget('items.'.$index);
                Session::save();
                return response()->json([
                    'success' =>'Logged in successfully.'
                    ]);
              }
              else{
                  return response()->json([
                  'success' =>'Login details are not valid.'
                  ]);
                }

        }
        else{
            return response()->json([
                'success' =>'No such email exist.'
                ]);
            }

}

  public function rateUser(Request $request){
    $request->validate([
      'userid' => 'required|integer|exists:users,id',
      'rating' => 'required|integer|between:1,5',
    ]);
    $client=$this->currentClient();

    Rate::updateOrCreate(
      ['userId' => $request->userid, 'clientId' => $client->id],
      ['rate' => $request->rating]
    );

    $ratings=round(Rate::where('userId','=',$request->userid)->avg('rate'),1);

    return response()->json([
      'success' =>'Thank you!',
      'ratings'=>"Ratings: ☆ $ratings"
    ]);
  }

  public function rateProduct(Request $request){
    $request->validate([
      'productid' => 'required|integer|exists:product,id',
      'rating' => 'required|integer|between:1,5',
    ]);
    $client=$this->currentClient();

    Productrate::updateOrCreate(
      ['productId' => $request->productid, 'clientId' => $client->id],
      ['rate' => $request->rating]
    );

    $ratings=round(Productrate::where('productId','=',$request->productid)->avg('rate'),1);

    return response()->json([
      'success' =>'Thank you!',
      'ratings'=>"Ratings: $ratings"
    ]);
  }

  public function addcomment(Request $request){
    $request->validate([
      'id' => 'required|integer|exists:product,id',
      'comment' => 'required|string|max:1000',
    ]);
    $client=$this->currentClient();

    Comment::create([
      'productId' => $request->id,
      'clientId' => $client->id,
      'comment' => $request->comment,
    ]);
    // The comment goes back into the page as HTML, so it is escaped first.
    $comment=e($request->comment);
    return response()->json([
      "success" =>"<tr><th style='padding:40px'>You</th>
      <td style='padding:40px'>$comment</td>
      </tr>"
    ]);
  }

  public function deleteComment(Request $request){
      // Buyers can only delete their own comments.
      $c = Comment::where('id', $request->id)->where('clientId', $this->currentClient()->id)->first();
      if(!$c){
        return response()->json(['success' =>'Comment not found.'], 404);
      }
      $c->delete();
      return response()->json([
          'success' =>'Comment has been removed'
      ]);
  }

  public function cart(){
    return view('cart',['client'=>$this->currentClient()]);
  }
  public function orderCart(Request $request){
      $c=Client::where('email','=',session('clientemail'))->first();
      if(!$c){
        return response()->json(['success' =>'Sign in first!']);
      }

      // Totals are computed from the product table; the browser only says what's in the cart.
      $checkout=new CartCheckout(session('items'));
      if($checkout->isEmpty()){
        return response()->json(['success' =>'Your cart is empty.']);
      }

      $dt=now()->addDays((int)$request->date);
      $checkout->place($c, (string)$request->paymentMethod, $request->address, $dt);

      session()->put('items', []);
      Session::save();

      return response()->json([
        'success' =>'added'
      ]);

  }

  public function addToCart(Request $request){
    if(session()->has('clientemail')){
      $request->validate(['id' => 'required|integer|exists:product,id']);
      // Stored as a string: increase/decrease/removeFromCart compare ids with ===.
      $id=(string)(int)$request->id;
      // The price always comes from the database, never from the request.
      $price=Product::findOrFail($id)->finalPrice();
      $item = ['id' => $id, 'quantity' => 1, 'price' => $price];
      Session::push('items', $item);
      Session::save();
      // session()->get('items');
      // session()->push('items', ['id' => '15', 'quantity' => 1]);
      return response()->json([
        'success' =>'Item added!'
      ]);
    }
    else{
      return response()->json([
        'success' =>'Sign in to complete your operation!'
      ]);
    }
  }

  public function ToCart(Request $request){
    if(session()->has('clientemail')){
      $request->validate([
        'productId' => 'required|integer|exists:product,id',
        'quantity' => 'required|integer|min:1',
      ]);
      // Stored as a string: increase/decrease/removeFromCart compare ids with ===.
      $id=(string)(int)$request->productId;
      $quantity=(int)$request->quantity;
      // The price always comes from the database, never from the request.
      $price=Product::findOrFail($id)->finalPrice();
      $item = ['id' => $id, 'quantity' => $quantity, 'price' => $price];
      Session::push('items', $item);
      Session::save();
      // session()->get('items');
      // session()->push('items', ['id' => '15', 'quantity' => 1]);
      return response()->json([
        'success' =>'Item added!'
      ]);
    }
    else{
      return response()->json([
        'success' =>'Sign in first!'
      ]);
    }
  }

  /** Position of a product in the session cart, or null. Cart ids are stored as strings. */
  private function cartIndex(array $items, $id)
  {
      foreach($items as $key => $item) {
          if ((string)$item['id'] === (string)$id) {
              return $key;
          }
      }
      return null;
  }

  public function removeFromCart(Request $request){
      $items = session('items', []);
      $index = $this->cartIndex($items, $request->id);
      if($index !== null){
        session()->forget('items.'.$index);
        Session::save();
      }

      return response()->json([
          'success' =>'Item removed!'
      ]);
  }

  public function increase(Request $request){
      $items = session('items', []);
      $index = $this->cartIndex($items, $request->id);
      if($index !== null && $items[$index]['quantity'] < 5){
        $items[$index]['quantity']++;
        session(['items' => $items]);
        Session::save();
      }

      return response()->json([
          'success' =>'increased'
      ]);
  }

  public function decrease(Request $request){
      $p = Product::find($request->id);
      if(!$p){
        abort(404);
      }

      $items = session('items', []);
      $index = $this->cartIndex($items, $request->id);
      if($index !== null && $items[$index]['quantity'] > 1){
        $items[$index]['quantity']--;
        session(['items' => $items]);
        Session::save();
      }

      return response()->json([
        'success' =>'decreased',
        'price' =>$p->finalPrice()
      ]);
  }

  public function sendEmail(Request $request){
    $request->validate([
      'to' => 'required|email|exists:users,email',
      'subject' => 'required|string|max:150',
      'message' => 'required|string|max:5000',
    ]);
    $client = $this->currentClient();
    $u = User::where('email','=',$request->to)->first();

    $data = [
      'recipient'=>$u->email,
      'recipientName'=>$u->name,
      'clientname'=>$client->name,
      'clientemail'=>$client->email,
      'subject'=>$request->subject,
      'body'=>$request->message
    ];

    // Sent from the site's own address; replies go to the buyer.
    Mail::send('layouts.email-clientToUser', $data, function($message) use ($data) {
      $message->to($data['recipient'])
      ->replyTo($data['clientemail'], $data['clientname'])
      ->subject($data['subject']);
    });

    return response()->json([
        "success" =>'Success'
    ]);
  }

  public function subscribe(Request $request){
    $request->validate(['userid' => 'required|integer']);
    $client = $this->currentClient();
    $user = User::find($request->userid);
    if($user == null || $client->status != 'verified'){
      return response()->json([
        "success" => "Verify your email first!"
      ]);
    }

    $subscribers = json_decode($user->subscribers ?? '[]', true) ?: [];
    if(!in_array($client->id, $subscribers)){
      $subscribers[] = $client->id;
    }
    $user->subscribers = json_encode(array_values($subscribers));
    $user->save();

    $data = [
      'recipient'=>$client->email,
      'replyTo'=>$user->email,
      'fromName'=>$user->name,
      'to'=>$client->name,
      'subject'=>'New Supplier Followed',
      'body'=>'Hello '.$client->name.', thanks for following my account.
      You will now receive emails from me everytime I post a new product or make a new promotion.'
    ];

    Mail::send('layouts.email-subscription', $data, function($message) use ($data) {
      $message->to($data['recipient'])
      ->replyTo($data['replyTo'], $data['fromName'])
      ->subject($data['subject']);
    });

    return response()->json([
      "success" => "You, $client->name, followed $user->name account."
    ]);
  }

  public function unsubscribe(Request $request){
    $request->validate(['userid' => 'required|integer']);
    $client = $this->currentClient();
    $user = User::find($request->userid);
    if($user == null){
      return response()->json([
        "success" => "This supplier doesn't exist."
      ]);
    }

    $subscribers = json_decode($user->subscribers ?? '[]', true) ?: [];
    $user->subscribers = json_encode(array_values(array_filter($subscribers, function($value) use ($client) {
        return $value != $client->id;
    })));
    $user->save();

    $data = [
      'recipient'=>$client->email,
      'to'=>$client->name,
      'subject'=>'Thank you,',
      'body'=>'Hello '.$client->name.', you unfollowed '.$user->name.' account.
      You won\'t receive new emails from this account.'
    ];

    Mail::send('layouts.email-subscription', $data, function($message) use ($data) {
      $message->to($data['recipient'])
      ->subject($data['subject']);
    });

    return response()->json([
      "success" => "You, $client->name, unfollowed $user->name account."
    ]);
  }

  public function addFav(Request $request){
    $request->validate(['id' => 'required|integer|exists:product,id']);
    $client = $this->currentClient();

    $f=Favorite::where('productId','=',$request->id)->where('clientId','=',$client->id)->first();
    if($f != null){
      $f->delete();
      return response()->json([
        "color"=>"#eee"
      ]);
    }

    Favorite::create([
      'productId' => $request->id,
      'clientId' => $client->id,
    ]);
    return response()->json([
      "color"=>"red"
    ]);
  }

  public function updateClient(Request $request)
  {
      $request->validate([
        'name' => 'required|string|max:255',
        'phone' => 'required|string|max:30',
        'address' => 'nullable|string|max:255',
        'cardNumber' => 'nullable|string|max:30',
      ]);
      $c = $this->currentClient();
      $c->name=$request->name;
      $c->phone=$request->phone;
      $c->address=$request->address;
      $c->card_number=$request->cardNumber;
      $c->save();
      return response()->json([
          'success' =>'Your changes successfully saved.'
      ]);
  }

  public function changePassword(Request $request)
  {
      $c = $this->currentClient();
      if(!Hash::check((string)$request->oldpassword, $c->password)){
        return response()->json([
          'success' =>'Old password is not correct.'
        ]);
      }
      if(strlen((string)$request->newpassword) < 8){
        return response()->json([
          'success' =>'The new password must be at least 8 characters.'
        ]);
      }
      $c->password=Hash::make($request->newpassword);
      $c->save();
      return response()->json([
          'success' =>'Password changed successfully!'
      ]);
  }

  public function logOut(Request $request) {
      session()->pull('clientemail');
      session()->pull('clientpassword'); // clears it from sessions created before the password fix
      session()->put('items', []);
      $request->session()->regenerate();
      return Redirect('/');
  }

}
